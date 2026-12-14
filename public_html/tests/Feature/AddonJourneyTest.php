<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\MakesSellers;
use Tests\TestCase;

/** Wholesale, affiliate, point of sale and reward points, each from the first step to the money. */
class AddonJourneyTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;

    private function needs(string $addon, string $table): void
    {
        if (!addon_is_activated($addon) || !Schema::hasTable($table)) {
            $this->markTestSkipped("The $addon add-on is not installed in this database.");
        }
    }

    private function account(string $type = 'customer'): User
    {
        $user = User::create(['name' => 'Journey ' . $type, 'email' => $type . '-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill(['user_type' => $type, 'email_verified_at' => now()])->save();

        return $user;
    }

    private function admin(): User
    {
        return User::where('user_type', 'admin')->firstOrFail();
    }

    private function setting(string $type, $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        Cache::forget('business_settings');
        Cache::forget('business_settings_map');
        app()->forgetInstance('kirb_settings_map');
    }

    private function paidOrder(User $buyer, int $seller, int $product, array $detail = []): Order
    {
        $order = new Order();
        $order->forceFill(['user_id' => $buyer->id, 'seller_id' => $seller, 'code' => 'JRN-' . uniqid(), 'grand_total' => 100, 'date' => time(),
            'payment_type' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'delivery_status' => 'confirmed',
            'shipping_address' => json_encode(['name' => 'B', 'phone' => '0', 'address' => 'A', 'city' => 'C', 'country' => 'Ethiopia'])])->save();
        DB::table('order_details')->insert($detail + ['order_id' => $order->id, 'seller_id' => $seller, 'product_id' => $product, 'price' => 100,
            'quantity' => 2, 'payment_status' => 'unpaid', 'delivery_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin())->post(route('orders.update_payment_status'), ['order_id' => $order->id, 'status' => 'paid'])->assertOk();

        return $order->fresh();
    }

    public function test_wholesale_the_price_drops_at_the_quantity_the_tier_starts(): void
    {
        $this->needs('wholesale', 'wholesale_prices');
        [$seller] = $this->seller();
        [$product, $stock] = $this->stocked($seller);
        DB::table('products')->where('id', $product)->update(['wholesale_product' => 1, 'published' => 1, 'approved' => 1]);
        DB::table('product_stocks')->where('id', $stock)->update(['qty' => 50]);
        DB::table('wholesale_prices')->insert(['product_stock_id' => $stock, 'min_qty' => 10, 'max_qty' => 20, 'price' => 60, 'created_at' => now(), 'updated_at' => now()]);
        $buyer = $this->account();
        $line = fn () => Cart::where('user_id', $buyer->id)->where('product_id', $product)->firstOrFail();

        $this->actingAs($buyer)->post(route('cart.addToCart'), ['id' => $product, 'quantity' => 2])->assertOk();
        $this->assertEquals(100, $line()->price);
        $this->actingAs($buyer)->post(route('cart.updateQuantity'), ['id' => $line()->id, 'quantity' => 12])->assertOk();
        $this->assertEquals([12, 60], [$line()->quantity, $line()->price]);
        $this->actingAs($buyer)->post(route('cart.updateQuantity'), ['id' => $line()->id, 'quantity' => 3])->assertOk();
        $this->assertEquals(100, $line()->price);
    }

    public function test_affiliate_from_application_to_being_paid(): void
    {
        $this->needs('affiliate_system', 'affiliate_users');
        $affiliate = $this->account();

        $this->actingAs($affiliate)->post(route('affiliate.store_affiliate_user'), ['element_0' => 'x', 'element_1' => 'x', 'element_2' => 'x', 'element_3' => 'x'])->assertRedirect();
        $row = DB::table('affiliate_users')->where('user_id', $affiliate->id)->first();
        $this->assertNotNull($row, 'the application was not saved');
        $this->actingAs($this->admin())->post(route('affiliate_user.approve', $row->id))->assertRedirect();
        $this->assertEquals(1, DB::table('affiliate_users')->where('id', $row->id)->value('status'));
        $this->actingAs($affiliate)->get(route('affiliate.user.index'))->assertOk();

        // a shopper who followed the affiliate's product link buys and pays
        DB::table('affiliate_options')->where('type', 'product_sharing')->update(['status' => 1, 'details' => json_encode(['commission' => 10, 'commission_type' => 'percent'])]);
        Cache::flush();
        app()->forgetInstance('kirb_affiliate_options_map');
        $affiliate->forceFill(['referral_code' => 'ref' . uniqid()])->save();
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $this->paidOrder($this->account(), $seller->id, $product, ['product_referral_code' => $affiliate->referral_code]);
        $balance = fn () => (float) DB::table('affiliate_users')->where('id', $row->id)->value('balance');
        $this->assertEquals(10.0, $balance());

        $this->actingAs($affiliate->fresh())->post(route('affiliate.withdraw_request.store'), ['amount' => 500]);
        $this->actingAs($affiliate->fresh())->post(route('affiliate.withdraw_request.store'), ['amount' => 10]);
        $this->assertEquals(0.0, $balance());
        $request = DB::table('affiliate_withdraw_requests')->where('user_id', $affiliate->id)->get();
        $this->assertCount(1, $request);
        $this->actingAs($this->admin())->post(route('withdraw_request.payment_store'), ['affiliate_withdraw_request_id' => $request[0]->id, 'payment_method' => 'bank'])->assertRedirect();
        $this->assertEquals(1, DB::table('affiliate_withdraw_requests')->where('id', $request[0]->id)->value('status'));
        $this->assertEquals(10, DB::table('affiliate_payments')->where('affiliate_user_id', $row->id)->sum('amount'));
    }

    public function test_point_of_sale_a_counter_sale_takes_the_stock_and_records_the_order(): void
    {
        $this->needs('pos_system', 'products');
        $this->setting('print_width', 80);
        $admin = $this->admin();
        [$product, $stock] = $this->stocked($admin);
        DB::table('products')->where('id', $product)->update(['added_by' => 'admin', 'published' => 1, 'approved' => 1]);
        $this->actingAs($admin);

        $this->get(route('poin-of-sales.index'))->assertOk();
        $this->post(route('pos.addToCart'), ['stock_id' => $stock])->assertOk();
        $this->post(route('pos.addToCart'), ['stock_id' => $stock])->assertOk();
        $this->withSession(['pos.temp_user_id' => session('pos.temp_user_id'),
            'pos.shipping_info' => ['name' => 'Walk in', 'phone' => '0', 'address' => 'Counter', 'email' => '', 'country' => 'Ethiopia', 'state' => '', 'city' => '', 'postal_code' => '']]);
        $before = (int) DB::table('orders')->max('id');
        $response = $this->post(route('pos.order_place'), ['payment_type' => 'cash', 'user_id' => '']);

        $response->assertOk();
        $this->assertSame(1, $response->json('success'), (string) $response->json('message'));
        $order = Order::where('id', '>', $before)->firstOrFail();
        $this->assertSame(['pos', 'paid'], [$order->order_from, $order->payment_status]);
        $this->assertEquals(3, DB::table('product_stocks')->where('id', $stock)->value('qty'));
        $this->get(route('admin.invoice.thermal_printer', $order->id))->assertOk();
    }

    public function test_reward_points_are_earned_on_payment_and_turned_into_wallet_money_once(): void
    {
        $this->needs('club_point', 'club_points');
        $this->setting('club_point_convert_rate', 10);
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $buyer = $this->account();

        $this->paidOrder($buyer, $seller->id, $product, ['earn_point' => 25]);
        $points = DB::table('club_points')->where('user_id', $buyer->id)->get();
        $this->assertCount(1, $points);
        $this->assertEquals(50, $points[0]->points);

        $this->actingAs($this->account())->post(route('convert_point_into_wallet'), ['el' => $points[0]->id])->assertForbidden();
        $this->actingAs($buyer)->post(route('convert_point_into_wallet'), ['el' => $points[0]->id])->assertOk();
        $this->actingAs($buyer)->post(route('convert_point_into_wallet'), ['el' => $points[0]->id]);
        $this->assertEquals(5.0, (float) $buyer->fresh()->balance);
        $this->assertSame(1, DB::table('wallets')->where('user_id', $buyer->id)->count());
    }
}
