<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Upload;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\MakesSellers;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\TestCase;

/** What a seller sends must not decide approval, featuring, money or other people's records. */
class SellerMoneyAndModerationTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;
    use StandsInForAddonLicenceCheck;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        config(['app.system_key' => 'test-system-key']);
        $this->withHeaders(['System-Key' => 'test-system-key']);
    }

    public function test_an_edit_cannot_approve_feature_or_hand_over_a_product(): void
    {
        [$me] = $this->seller();
        [$other] = $this->seller();
        $product = Product::find($this->product($me));
        DB::table('products')->where('id', $product->id)->update(['approved' => 0, 'featured' => 0, 'todays_deal' => 0, 'num_of_sale' => 0]);
        $this->actingAs($me);

        (new ProductService)->update($this->productInput(['approved' => 1, 'featured' => 1, 'todays_deal' => 1,
            'user_id' => $other->id, 'added_by' => 'admin', 'num_of_sale' => 999]), $product->fresh());

        $after = DB::table('products')->where('id', $product->id)->first();
        $this->assertSame([0, 0, 0, $me->id, 'seller', 0], [(int) $after->approved, (int) $after->featured,
            (int) $after->todays_deal, (int) $after->user_id, $after->added_by, (int) $after->num_of_sale]);
    }

    public function test_an_edit_keeps_the_featuring_the_admin_gave(): void
    {
        [$me] = $this->seller();
        $id = $this->product($me);
        DB::table('products')->where('id', $id)->update(['featured' => 1, 'todays_deal' => 1]);
        $this->actingAs($me);

        (new ProductService)->update($this->productInput(), Product::find($id));

        $this->assertSame([1, 1], [(int) Product::find($id)->featured, (int) Product::find($id)->todays_deal]);
    }

    public function test_a_new_wholesale_product_cannot_feature_itself(): void
    {
        [$me] = $this->seller();
        $this->actingAs($me);

        $product = (new \App\Services\WholesaleService)->store($this->productInput(['user_id' => $me->id, 'sku' => 's',
            'unit_price' => 10, 'current_stock' => 1, 'featured' => 1, 'todays_deal' => 1, 'num_of_sale' => 999, 'category_id' => 1,
            'slug' => 'audit-' . uniqid()]));

        $row = DB::table('products')->where('id', $product->id)->first();
        $this->assertSame([0, 0, 0], [(int) $row->featured, (int) $row->todays_deal, (int) $row->num_of_sale]);
    }

    public function test_a_counter_sale_can_only_be_booked_to_a_customer(): void
    {
        $this->skipUnlessPosIsInstalled();
        [$me] = $this->seller();
        [$victim] = $this->seller();

        $this->actingAs($me)->post(route('seller.pos.updateSessionUserCartData'), ['userId' => $victim->id])->assertNotFound();
        $this->assertNull(session('pos.user_id'));

        Sanctum::actingAs($me, ['*']);
        $this->postJson('/api/v2/seller/pos/update-session-user', ['userId' => $victim->id])->assertNotFound();
        $this->postJson('/api/v2/seller/pos/order-place', ['payment_type' => 'cash', 'user_id' => $victim->id])->assertNotFound();
    }

    public function test_buying_a_package_never_charges_an_old_checkout_order(): void
    {
        \Illuminate\Support\Facades\Http::fake();
        // Everything Chapa needs to start a charge, so that only the guard can stop it.
        config(['services.chapa.secret' => 'test-only']);
        DB::table('currencies')->where('id', get_setting('system_default_currency'))->update(['code' => 'ETB']);
        \Illuminate\Support\Facades\Cache::flush();
        [$me] = $this->seller();
        $order = DB::table('combined_orders')->insertGetId(['user_id' => $me->id, 'grand_total' => 50,
            'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($me)->withSession(['payment_type' => 'seller_package_payment', 'combined_order_id' => $order]);

        (new \App\Http\Controllers\Payment\ChapaController)->pay(new \Illuminate\Http\Request);

        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_the_app_cannot_withdraw_the_same_balance_twice(): void
    {
        [$me] = $this->seller();
        DB::table('shops')->where('user_id', $me->id)->update(['admin_to_pay' => 1000]);
        Sanctum::actingAs($me, ['*']);

        foreach ([-50, 'abc'] as $amount) {
            $this->postJson('/api/v2/seller/withdraw-request/store', ['amount' => $amount])->assertJson(['result' => false]);
        }
        $this->postJson('/api/v2/seller/withdraw-request/store', ['amount' => 1000])->assertJson(['result' => true]);
        $this->postJson('/api/v2/seller/withdraw-request/store', ['amount' => 1000])->assertJson(['result' => false]);

        $this->assertSame(1, DB::table('seller_withdraw_requests')->where('user_id', $me->id)->count());
    }

    public function test_a_paid_package_cannot_be_taken_as_a_free_one(): void
    {
        $this->skipUnlessAddonsAreInstalled();
        [$me] = $this->seller();
        $free = $this->package(0, 5);
        $paid = $this->package(5000, 500);
        Sanctum::actingAs($me, ['*']);

        $this->postJson('/api/v2/seller/seller-package/free-package', ['seller_package_id' => $free, 'package_id' => $paid])
            ->assertJson(['result' => false]);

        $this->assertNotSame($paid, (int) DB::table('shops')->where('user_id', $me->id)->value('seller_package_id'));
    }

    public function test_an_offline_package_request_records_the_price(): void
    {
        $this->skipUnlessAddonsAreInstalled();
        [$me] = $this->seller();
        $paid = $this->package(5000, 500);
        Sanctum::actingAs($me, ['*']);

        $this->postJson('/api/v2/seller/seller-package/offline-payment', ['package_id' => $paid, 'payment_option' => 'bank', 'trx_id' => 'T1'])
            ->assertJson(['result' => true]);

        $this->assertEquals(5000, DB::table('seller_package_payments')->where('user_id', $me->id)->value('amount'));
    }

    public function test_the_apps_point_of_sale_cannot_touch_another_shops_stock_or_cart(): void
    {
        $this->skipUnlessPosIsInstalled();
        [$me] = $this->seller();
        [$other] = $this->seller();
        [$product, $stock] = $this->stocked($other);
        $line = DB::table('carts')->insertGetId(['owner_id' => $other->id, 'temp_user_id' => 'someone', 'product_id' => $product,
            'variation' => '', 'quantity' => 1, 'price' => 100, 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($me, ['*']);

        $this->postJson('/api/v2/seller/pos/add-to-cart', ['stock_id' => $stock])->assertForbidden();
        $this->postJson('/api/v2/seller/pos/update-cart', ['cart_id' => $line, 'quantity' => 4]);
        $this->getJson('/api/v2/seller/pos/delete-cart/' . $line);
        $this->postJson('/api/v2/seller/pos/delete-cart/' . $line, ['id' => $line]);

        $this->assertSame(1, (int) DB::table('carts')->where('id', $line)->value('quantity'));
    }

    public function test_the_apps_point_of_sale_takes_only_known_payment_types(): void
    {
        $this->skipUnlessPosIsInstalled();
        [$me] = $this->seller();
        [, $stock] = $this->stocked($me);
        Sanctum::actingAs($me, ['*']);
        $cart = $this->postJson('/api/v2/seller/pos/add-to-cart', ['stock_id' => $stock])->assertOk()->json();
        $sale = ['temp_usder_id' => $cart['temUserId'], 'user_id' => null, 'shippingCost' => 0, 'discount' => 0,
            'shippingInfo' => ['name' => 'A', 'phone' => '1', 'address' => 'B']];

        $this->postJson('/api/v2/seller/pos/order-place', ['payment_type' => 'anything'] + $sale)->assertStatus(422);
        $this->postJson('/api/v2/seller/pos/order-place', ['payment_type' => 'cash', 'discount' => 100000] + $sale)->assertJson(['result' => false]);
        $this->postJson('/api/v2/seller/pos/order-place', ['payment_type' => 'cash', 'shippingCost' => -50] + $sale)->assertStatus(422);

        $this->assertSame(0, DB::table('orders')->where('seller_id', $me->id)->count());
    }

    public function test_a_pos_sale_cannot_read_an_address_the_chosen_customer_does_not_own(): void
    {
        $this->skipUnlessPosIsInstalled();
        [$me] = $this->seller();
        [$victim] = $this->seller();
        $address = DB::table('addresses')->insertGetId(['user_id' => $victim->id, 'address' => 'Private street',
            'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($me)->post(route('seller.pos.set-shipping-address'), ['address_id' => $address])->assertNotFound();
        $this->assertNull(session('pos.shipping_info'));
    }

    public function test_a_seller_can_only_add_a_counter_address_for_a_customer(): void
    {
        [$me] = $this->seller();
        [$other] = $this->seller();

        $this->actingAs($me)->post(route('addresses.store'), ['customer_id' => $other->id, 'address' => 'Planted',
            'country_id' => 1, 'state_id' => 1, 'city_id' => 1])->assertNotFound();

        $this->assertDatabaseMissing('addresses', ['user_id' => $other->id]);
    }

    public function test_a_verification_file_must_be_a_picture_or_pdf(): void
    {
        [$me] = $this->seller();
        DB::table('business_settings')->where('type', 'verification_form')
            ->update(['value' => json_encode([['type' => 'file', 'label' => 'Licence']])]);
        // A real temporary file: a faked upload reports the type its name claims, not what it holds.
        $path = tempnam(sys_get_temp_dir(), 'licence');
        file_put_contents($path, "<?php echo 'x';");
        $script = new UploadedFile($path, 'licence.jpg', 'image/jpeg', null, true);
        $before = glob(public_path('uploads/verification_form/*'));

        $this->actingAs($me)->post(route('seller.shop.verify.store'), ['element_0' => $script])->assertSessionHasErrors('element_0');
        Sanctum::actingAs($me, ['*']);
        $this->post('/api/v2/seller/shop-verify-info-store', ['element_0' => $script], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame($before, glob(public_path('uploads/verification_form/*')));
        $this->assertNull(DB::table('shops')->where('user_id', $me->id)->value('verification_info'));
    }

    private function productInput(array $extra = []): array
    {
        return $extra + ['name' => 'Edited', 'unit' => 'pc', 'description' => 'd', 'lang' => config('app.default_language'),
            'slug' => null, 'tags' => [null], 'date_range' => null, 'meta_title' => null, 'meta_description' => null,
            'meta_img' => null, 'thumbnail_img' => null, 'button' => 'publish'];
    }

    private function package(int $amount, int $limit): int
    {
        return DB::table('seller_packages')->insertGetId(['name' => 'Audit ' . uniqid(), 'amount' => $amount,
            'product_upload_limit' => $limit, 'duration' => 30, 'created_at' => now(), 'updated_at' => now()]);
    }
}
