<?php

namespace Tests\Feature;

use App\Models\User;
use App\Utility\PosUtility;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\TestCase;

/** Admin screens that move stock or money. */
class AdminMoneyTest extends TestCase
{
    use DatabaseTransactions;
    use StandsInForAddonLicenceCheck;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        if (Schema::hasTable('affiliate_withdraw_requests')) {
            foreach (['affiliate_system', 'offline_payment', 'pos_system'] as $addon) {
                DB::table('addons')->updateOrInsert(['unique_identifier' => $addon], ['name' => $addon, 'activated' => 1]);
            }
        }
        $this->standInForAddonLicenceCheck();
        $this->admin = User::where('user_type', 'admin')->firstOrFail();
        $this->actingAs($this->admin);
    }

    private function user(string $type, float $balance = 0): User
    {
        $user = User::create(['name' => "Audit $type", 'email' => 'audit-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill(['user_type' => $type, 'balance' => $balance, 'email_verified_at' => now()])->save();

        return $user;
    }

    /** @return array{0: object, 1: object} two physical in-house product stocks */
    private function stocks(): array
    {
        return DB::table('product_stocks')->join('products', 'products.id', '=', 'product_id')->where('products.digital', 0)
            ->where('qty', '>', 2)->select('product_stocks.*')->orderBy('product_stocks.id')->get()->unique('product_id')->take(2)->values()->all();
    }

    private function cart(?int $userId, ?string $guest, object $stock, int $quantity): int
    {
        return DB::table('carts')->insertGetId([
            'owner_id' => $this->admin->id, 'user_id' => $userId, 'temp_user_id' => $guest, 'product_id' => $stock->product_id,
            'variation' => $stock->variant, 'price' => 100, 'tax' => 0, 'shipping_cost' => 0, 'quantity' => $quantity,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sell(?int $userId, ?string $guest): array
    {
        return PosUtility::orderStore([
            'user_id' => $userId, 'temp_usder_id' => $guest, 'shippingCost' => 0, 'discount' => 0, 'payment_type' => 'cash_on_delivery',
            'shippingInfo' => ['name' => 'Walk in', 'phone' => '0911000000', 'address' => 'Shop', 'email' => 'walkin@localhost.test'],
        ]);
    }

    public function test_a_pos_sale_leaves_other_shoppers_carts_alone(): void
    {
        [$stock, $other] = $this->stocks();
        $shopper = $this->user('customer');
        $buyer = $this->user('customer');

        foreach ([[null, 'audit-pos-walkin'], [$buyer->id, null]] as [$userId, $guest]) {
            $sold = $this->cart($userId, $guest, $stock, 1);
            $loggedIn = $this->cart($shopper->id, null, $other, 1);
            $visitor = $this->cart(null, 'audit-web-visitor-' . uniqid(), $other, 1);

            $this->assertSame(1, $this->sell($userId, $guest)['success']);
            // Same-second sales must not collide on the unique order code.
            $this->assertMatchesRegularExpression('/^\d{8}-\d{6}-[0-9A-F]{8}$/', \App\Models\Order::latest('id')->value('code'));

            $this->assertDatabaseMissing('carts', ['id' => $sold]);
            $this->assertDatabaseHas('carts', ['id' => $loggedIn]);
            $this->assertDatabaseHas('carts', ['id' => $visitor]);
        }
    }

    public function test_a_pos_sale_that_runs_out_of_stock_changes_nothing(): void
    {
        [$first, $second] = $this->stocks();
        $this->cart(null, 'audit-pos-short', $first, 1);
        $this->cart(null, 'audit-pos-short', $second, $second->qty + 1);
        $orders = DB::table('orders')->count();
        $details = DB::table('order_details')->count();

        $this->assertSame(0, $this->sell(null, 'audit-pos-short')['success']);

        $this->assertSame((int) $first->qty, (int) DB::table('product_stocks')->where('id', $first->id)->value('qty'));
        $this->assertSame($orders, DB::table('orders')->count());
        $this->assertSame($details, DB::table('order_details')->count());
    }

    public function test_a_pos_sale_that_crashes_part_way_changes_nothing(): void
    {
        [$first, $second] = $this->stocks();
        $this->cart(null, 'audit-pos-crash', $first, 1);
        $second->variant = 'audit-no-such-variant';
        $this->cart(null, 'audit-pos-crash', $second, 1);
        $orders = DB::table('orders')->count();
        $level = DB::transactionLevel();

        try {
            $this->sell(null, 'audit-pos-crash');
            $this->fail('A cart line with no stock record should not sell.');
        } catch (\ErrorException $e) {
        }

        $this->assertSame($level, DB::transactionLevel(), 'the transaction was left open');
        $this->assertSame((int) $first->qty, (int) DB::table('product_stocks')->where('id', $first->id)->value('qty'));
        $this->assertSame($orders, DB::table('orders')->count());
    }

    public function test_a_bad_import_file_imports_nothing(): void
    {
        $products = DB::table('products')->count();
        $header = 'name,description,category_id,multi_categories,brand_id,video_provider,video_link,tags,unit_price,unit,'
            . 'slug,current_stock,sku,meta_title,meta_description,thumbnail_img,photos,est_shipping_days';
        $good = 'Audit import,Text,1,,,,,,10,pc,audit-import,5,AUD-1,,,,,';
        $nameless = ',Text,1,,,,,,10,pc,audit-nameless,5,AUD-2,,,,,';
        $upload = fn (string $csv) => $this->from(route('product_bulk_upload.index'))
            ->post(route('bulk_product_upload'), ['bulk_file' => UploadedFile::fake()->createWithContent('products.csv', $csv)])
            ->assertRedirect(route('product_bulk_upload.index'))->assertSessionHas('flash_notification');

        $upload("$header\n$good\n$nameless\n");
        $this->assertSame($products, DB::table('products')->count(), 'rows before the bad one were kept');

        $upload("$header\n$good\n");
        $this->assertSame($products + 1, DB::table('products')->count());
    }

    public function test_a_rejected_admin_form_says_why(): void
    {
        $this->from(route('brands.index'))->followingRedirects()->post(route('brands.store'), [])
            ->assertOk()->assertSee('The name field is required.');
        $this->assertDatabaseMissing('brands', ['name' => null]);
    }

    /** @return array{0: User, 1: int} a seller and their shop, owed the given amount */
    private function shop(float $owed): array
    {
        $seller = $this->user('seller');
        $id = DB::table('shops')->insertGetId(['user_id' => $seller->id, 'name' => 'Audit shop', 'slug' => 'audit-shop-' . uniqid(),
            'admin_to_pay' => $owed, 'created_at' => now(), 'updated_at' => now()]);

        return [$seller, $id];
    }

    private function owed(int $shop): float
    {
        return (float) DB::table('shops')->where('id', $shop)->value('admin_to_pay');
    }

    public function test_a_seller_cannot_be_paid_more_than_is_owed(): void
    {
        [$seller, $shop] = $this->shop(100);
        $pay = fn ($amount) => $this->post(route('commissions.pay_to_seller'), ['shop_id' => $shop, 'amount' => $amount,
            'payment_option' => 'cash', 'payment_withdraw' => 'payment']);

        $pay(500)->assertSessionHas('flash_notification');
        $this->assertSame(100.0, $this->owed($shop));
        $this->assertSame(0, DB::table('payments')->where('seller_id', $seller->id)->count());

        $this->post(route('commissions.pay_to_seller'), ['shop_id' => $shop, 'amount' => 500, 'payment_withdraw' => 'payment']);
        $this->assertSame(100.0, $this->owed($shop), 'a payout with no method was booked as the seller paying');

        $pay(40);
        $this->assertSame(60.0, $this->owed($shop));
    }

    public function test_a_withdraw_request_only_pays_the_seller_who_made_it(): void
    {
        [$asking] = $this->shop(100);
        [$other, $otherShop] = $this->shop(100);
        $request = DB::table('seller_withdraw_requests')->insertGetId(['user_id' => $asking->id, 'amount' => 30, 'status' => '0',
            'viewed' => '0', 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('commissions.pay_to_seller'), ['shop_id' => $otherShop, 'amount' => 30, 'payment_option' => 'cash',
            'payment_withdraw' => 'withdraw_request', 'withdraw_request_id' => $request]);

        $this->assertSame(100.0, $this->owed($otherShop));
        $this->assertSame(0, (int) DB::table('seller_withdraw_requests')->where('id', $request)->value('status'));
    }

    public function test_a_wallet_recharge_is_credited_once(): void
    {
        if (!Schema::hasColumn('wallets', 'approval')) {
            $this->markTestSkipped('The offline payment add-on is not installed in this database.');
        }
        $customer = $this->user('customer', 10);
        $id = DB::table('wallets')->insertGetId(['user_id' => $customer->id, 'amount' => 50, 'approval' => 0, 'offline_payment' => 1,
            'payment_method' => 'bank', 'created_at' => now(), 'updated_at' => now()]);
        $set = function (int $status) use ($id, $customer) {
            $this->post(route('offline_recharge_request.approved'), compact('id', 'status'))->assertOk();

            return (float) DB::table('users')->where('id', $customer->id)->value('balance');
        };

        $this->assertSame(10.0, $set(0), 'switching off a request that was never approved');
        $this->assertSame(60.0, $set(1));
        $this->assertSame(60.0, $set(1), 'approving twice');
        $this->assertSame(10.0, $set(0));
    }

    private function affiliate(float $balance): array
    {
        if (!Schema::hasTable('affiliate_withdraw_requests')) {
            $this->markTestSkipped('The affiliate add-on is not installed in this database.');
        }
        $user = $this->user('customer');
        $id = DB::table('affiliate_users')->insertGetId(['user_id' => $user->id, 'balance' => $balance, 'status' => 1,
            'informations' => '[]', 'created_at' => now(), 'updated_at' => now()]);

        return [$user, $id];
    }

    public function test_an_affiliate_cannot_be_paid_more_than_is_owed(): void
    {
        [, $id] = $this->affiliate(100);
        foreach ([-5, 0, 500, 'abc'] as $amount) {
            $this->post(route('affiliate_user.payment_store'), ['affiliate_user_id' => $id, 'amount' => $amount, 'payment_method' => 'bank'])
                ->assertSessionHas('flash_notification');
            session()->forget('flash_notification');
        }
        $this->assertSame(100.0, (float) DB::table('affiliate_users')->where('id', $id)->value('balance'));
        $this->assertSame(0, DB::table('affiliate_payments')->where('affiliate_user_id', $id)->count());
        $this->post(route('affiliate_user.payment_store'), ['affiliate_user_id' => $id, 'amount' => 40, 'payment_method' => 'bank']);

        $this->assertSame(60.0, (float) DB::table('affiliate_users')->where('id', $id)->value('balance'));
        $this->assertSame(1, DB::table('affiliate_payments')->where('affiliate_user_id', $id)->count());
    }

    public function test_a_withdraw_request_is_paid_once_at_the_requested_amount(): void
    {
        [$user, $id] = $this->affiliate(100);
        $request = DB::table('affiliate_withdraw_requests')->insertGetId(['user_id' => $user->id, 'amount' => 30, 'status' => 0,
            'created_at' => now(), 'updated_at' => now()]);
        $data = ['affiliate_user_id' => $id, 'affiliate_withdraw_request_id' => $request, 'amount' => 999, 'payment_method' => 'bank'];

        $this->post(route('withdraw_request.payment_store'), $data);
        $this->post(route('withdraw_request.payment_store'), $data);

        $payments = DB::table('affiliate_payments')->where('affiliate_user_id', $id)->pluck('amount');
        $this->assertCount(1, $payments);
        $this->assertSame(30.0, (float) $payments[0]);
    }

    public function test_an_affiliate_cannot_ask_to_withdraw_a_negative_amount(): void
    {
        [$user, $id] = $this->affiliate(100);

        // A configured minimum would hide the missing check.
        DB::table('affiliate_configs')->where('type', 'minimum_affiliate_withdraw_amount')->delete();

        $this->actingAs($user)->post(route('affiliate.withdraw_request.store'), ['amount' => -500]);

        $this->assertSame(100.0, (float) DB::table('affiliate_users')->where('id', $id)->value('balance'));
        $this->assertDatabaseMissing('affiliate_withdraw_requests', ['user_id' => $user->id]);
    }
}
