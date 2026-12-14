<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/** One seller must not reach another seller's shop, orders or products. */
class SellerHardeningTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{0: User, 1: int} a verified seller and their shop id */
    private function seller(): array
    {
        $user = User::create(['name' => 'Audit seller', 'email' => 'audit-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill(['user_type' => 'seller', 'email_verified_at' => now()])->save();
        $shop = DB::table('shops')->insertGetId(['user_id' => $user->id, 'name' => 'Audit shop', 'slug' => 'audit-shop-' . uniqid(),
            'verification_status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return [$user, $shop];
    }

    private function order(User $seller, string $code): int
    {
        return DB::table('orders')->insertGetId(['seller_id' => $seller->id, 'code' => $code, 'grand_total' => 10,
            'date' => time(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function product(User $seller, int $category = 1): int
    {
        return DB::table('products')->insertGetId(['name' => 'Audit ' . Str::random(8), 'user_id' => $seller->id, 'added_by' => 'seller',
            'category_id' => $category, 'unit_price' => 100, 'slug' => 'audit-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_seller_cannot_change_another_shop(): void
    {
        [$me, $mine] = $this->seller();
        [, $theirs] = $this->seller();

        $this->actingAs($me)->post(route('seller.shop.update'), ['shop_id' => $theirs, 'name' => 'Taken over', 'address' => 'Nowhere']);

        $this->assertSame('Audit shop', DB::table('shops')->where('id', $theirs)->value('name'));
        $this->assertSame('Taken over', DB::table('shops')->where('id', $mine)->value('name'));
    }

    public function test_an_order_export_only_holds_the_sellers_own_orders(): void
    {
        [$me] = $this->seller();
        [$other] = $this->seller();
        $mine = $this->order($me, 'AUDIT-MINE');
        $theirs = $this->order($other, 'AUDIT-THEIRS');
        Excel::fake();

        $this->actingAs($me)->get(route('seller.order-bulk-export', ['id' => [$mine, $theirs]]))->assertOk();

        Excel::assertDownloaded('orders.xlsx', fn ($export) => $export->collection()->pluck('code')->all() === ['AUDIT-MINE']);
    }

    public function test_product_lookup_only_returns_the_sellers_own_products(): void
    {
        [$me] = $this->seller();
        [$other] = $this->seller();
        $mine = $this->product($me);
        $theirs = $this->product($other);

        $this->actingAs($me)->post(route('seller.get-selected-products'), ['product_ids' => [$mine, $theirs]])
            ->assertOk()
            ->assertSee(DB::table('products')->where('id', $mine)->value('name'))
            ->assertDontSee(DB::table('products')->where('id', $theirs)->value('name'));
    }

    public function test_a_category_discount_must_be_a_percentage(): void
    {
        [$me] = $this->seller();
        $id = $this->product($me);

        foreach ([150, -20, 'free'] as $discount) {
            $this->actingAs($me)->postJson(route('seller.set_product_discount'), ['category_id' => 1, 'discount' => $discount, 'date_range' => null])
                ->assertStatus(422);
        }
        $this->assertSame(0.0, (float) DB::table('products')->where('id', $id)->value('discount'));
    }

    public function test_no_seller_link_changes_data(): void
    {
        $changes = ['destroy', 'duplicate', 'set_default', 'product_destroy_seller', 'bid_destroy_seller'];
        $open = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'seller/') && in_array('GET', $route->methods(), true)
                && in_array($route->getActionMethod(), $changes, true))
            ->map(fn ($route) => $route->uri())->values()->all();

        $this->assertSame([], $open);
    }

    public function test_the_seller_layout_posts_every_changing_link(): void
    {
        [$me] = $this->seller();
        $html = $this->actingAs($me)->get(route('seller.products'))->assertOk()->getContent();
        preg_match('/data-post-links="([^"]*)"/', $html, $found);
        $patterns = json_decode(html_entity_decode($found[1] ?? '[]'), true);

        foreach (['seller.products.destroy', 'seller.products.duplicate', 'seller.coupon.destroy', 'seller.addresses.set_default',
            'seller.my_uploads.destroy'] as $name) {
            $path = route($name, 1, false);
            $this->assertNotEmpty(array_filter($patterns, fn ($p) => preg_match('#' . $p . '#', $path)), $name);
        }
    }

    private function sale(User $seller, string $payment): int
    {
        $order = DB::table('orders')->insertGetId(['seller_id' => $seller->id, 'user_id' => $seller->id, 'code' => 'AUDIT-' . uniqid(),
            'grand_total' => 100, 'payment_type' => $payment, 'payment_status' => 'unpaid', 'delivery_status' => 'pending',
            'shipping_address' => '{"phone":"0911000000"}', 'date' => time(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_details')->insert(['order_id' => $order, 'seller_id' => $seller->id, 'product_id' => $this->product($seller),
            'price' => 100, 'quantity' => 1, 'payment_status' => 'unpaid', 'delivery_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        return $order;
    }

    private function paymentStatus(int $order): string
    {
        return (string) DB::table('orders')->where('id', $order)->value('payment_status');
    }

    public function test_a_seller_cannot_mark_an_unpaid_online_order_paid(): void
    {
        $this->adminManagesOrders(false);
        [$me, $shop] = $this->seller();
        $order = $this->sale($me, 'chapa');

        $this->actingAs($me)->post(route('seller.orders.update_payment_status'), ['order_id' => $order, 'status' => 'paid']);
        $this->assertSame('unpaid', $this->paymentStatus($order), 'website');

        config(['app.system_key' => 'test-system-key']);
        \Laravel\Sanctum\Sanctum::actingAs($me);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/seller/orders/update-payment-status', ['order_id' => $order, 'status' => 'paid']);
        $this->assertSame('unpaid', $this->paymentStatus($order), 'seller app');
        $this->assertSame(0.0, (float) DB::table('shops')->where('id', $shop)->value('admin_to_pay'));
    }

    public function test_a_seller_can_still_mark_a_cash_order_paid_once(): void
    {
        $this->adminManagesOrders(false);
        [$me] = $this->seller();
        $order = $this->sale($me, 'cash_on_delivery');
        $set = fn ($status) => $this->actingAs($me)->post(route('seller.orders.update_payment_status'), ['order_id' => $order, 'status' => $status]);

        $set('paid')->assertOk();
        $this->assertSame('paid', $this->paymentStatus($order));
        $set('unpaid');
        $this->assertSame('paid', $this->paymentStatus($order), 'a paid order was switched back');
    }

    public function test_a_seller_cannot_change_an_order_that_admin_manages(): void
    {
        [$me] = $this->seller();
        $order = $this->sale($me, 'cash_on_delivery');
        $this->adminManagesOrders(true);
        $status = fn () => (array) DB::table('orders')->where('id', $order)->first(['payment_status', 'delivery_status']);
        $untouched = ['payment_status' => 'unpaid', 'delivery_status' => 'pending'];

        $this->actingAs($me)->post(route('seller.orders.update_delivery_status'), ['order_id' => $order, 'status' => 'delivered'])->assertForbidden();
        $this->actingAs($me)->post(route('seller.orders.update_payment_status'), ['order_id' => $order, 'status' => 'paid'])->assertForbidden();
        $this->assertSame($untouched, $status(), 'website');

        config(['app.system_key' => 'test-system-key']);
        \Laravel\Sanctum\Sanctum::actingAs($me);
        $app = $this->withHeaders(['System-Key' => 'test-system-key']);
        $app->postJson('/api/v2/seller/orders/update-delivery-status', ['order_id' => $order, 'status' => 'delivered']);
        $app->postJson('/api/v2/seller/orders/update-payment-status', ['order_id' => $order, 'status' => 'paid']);
        $this->assertSame($untouched, $status(), 'seller app');
    }

    private function adminManagesOrders(bool $yes): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'product_manage_by_admin'], ['value' => (int) $yes]);
        \Illuminate\Support\Facades\Cache::forget('business_settings');
        \Illuminate\Support\Facades\Cache::forget('business_settings_map');
        app()->forgetInstance('kirb_settings_map');
    }

    public function test_a_seller_cannot_invent_a_delivery_status(): void
    {
        $this->adminManagesOrders(false);
        [$me] = $this->seller();
        $order = $this->sale($me, 'cash_on_delivery');

        $this->actingAs($me)->postJson(route('seller.orders.update_delivery_status'), ['order_id' => $order, 'status' => 'teleported'])
            ->assertStatus(422);
        $this->assertSame('pending', DB::table('orders')->where('id', $order)->value('delivery_status'));
    }

    private function requiresPos(): void
    {
        if (!addon_is_activated('pos_system')) {
            $this->markTestSkipped('The point of sale add-on is not installed in this database.');
        }
    }

    private function posLine(User $owner, ?string $guest, int $product): int
    {
        return DB::table('carts')->insertGetId(['owner_id' => $owner->id, 'temp_user_id' => $guest, 'product_id' => $product,
            'variation' => '', 'price' => 100, 'tax' => 0, 'shipping_cost' => 0, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function stocked(User $seller): array
    {
        $product = $this->product($seller);
        DB::table('products')->where('id', $product)->update(['min_qty' => 1]);
        $stock = DB::table('product_stocks')->insertGetId(['product_id' => $product, 'variant' => '', 'price' => 100, 'qty' => 5,
            'created_at' => now(), 'updated_at' => now()]);

        return [$product, $stock];
    }

    public function test_a_pos_cannot_touch_another_persons_cart(): void
    {
        $this->requiresPos();
        [$me] = $this->seller();
        [$product] = $this->stocked($me);
        $mine = $this->posLine($me, 'audit-pos', $product);
        $shopper = $this->posLine($me, 'audit-shopper', $product);
        $this->actingAs($me)->withSession(['pos.temp_user_id' => 'audit-pos']);

        $this->post(route('seller.pos.removeFromCart'), ['id' => $shopper]);
        $this->post(route('seller.pos.updateQuantity'), ['cartId' => $shopper, 'quantity' => 4]);
        $this->assertSame(1, (int) DB::table('carts')->where('id', $shopper)->value('quantity'));
        $this->post(route('seller.pos.updateQuantity'), ['cartId' => $mine, 'quantity' => -3]);
        $this->assertSame(1, (int) DB::table('carts')->where('id', $mine)->value('quantity'), 'negative quantity');

        $this->post(route('seller.pos.removeFromCart'), ['id' => $mine]);
        $this->assertDatabaseMissing('carts', ['id' => $mine]);
    }

    public function test_a_pos_only_sells_the_sellers_own_products(): void
    {
        $this->requiresPos();
        [$me] = $this->seller();
        [$other] = $this->seller();
        [$theirs, $stock] = $this->stocked($other);

        $this->actingAs($me)->post(route('seller.pos.addToCart'), ['stock_id' => $stock]);

        $this->assertDatabaseMissing('carts', ['product_id' => $theirs]);

        [$mine, $myStock] = $this->stocked($me);
        $this->post(route('seller.pos.addToCart'), ['stock_id' => $myStock])->assertOk();
        $this->assertDatabaseHas('carts', ['product_id' => $mine]);
    }

    public function test_cash_taken_at_the_sellers_counter_is_not_owed_to_them_again(): void
    {
        $this->requiresPos();
        [$me, $shop] = $this->seller();
        [$product] = $this->stocked($me);
        DB::table('business_settings')->updateOrInsert(['type' => 'vendor_commission_activation'], ['value' => '1']);
        DB::table('business_settings')->updateOrInsert(['type' => 'vendor_commission'], ['value' => '10']);
        DB::table('business_settings')->updateOrInsert(['type' => 'category_wise_commission'], ['value' => '0']);
        DB::table('business_settings')->updateOrInsert(['type' => 'product_manage_by_admin'], ['value' => '0']);
        \Illuminate\Support\Facades\Cache::forget('business_settings');
        [$buyer] = $this->seller();
        DB::table('users')->where('id', $buyer->id)->update(['user_type' => 'customer']); // the counter only sells to customers
        DB::table('carts')->where('id', $this->posLine($me, null, $product))->update(['user_id' => $buyer->id]);
        \Illuminate\Support\Facades\Mail::fake();

        $this->actingAs($me)->withSession(['pos.user_id' => $buyer->id,
            'pos.shipping_info' => ['name' => 'Walk in', 'phone' => '0911000000', 'address' => 'Shop', 'email' => 'walkin@localhost.test']])
            ->post(route('seller.pos.order_place'), ['user_id' => $buyer->id, 'payment_type' => 'cash'])
            ->assertJsonPath('success', 1);

        $this->assertSame(-10.0, (float) DB::table('shops')->where('id', $shop)->value('admin_to_pay'));
    }

    public function test_a_seller_cannot_see_or_delete_bids_on_another_sellers_auction(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('auction_product_bids')) {
            $this->markTestSkipped('The auction add-on is not installed in this database.');
        }
        [$me] = $this->seller();
        [$other] = $this->seller();
        $theirs = $this->product($other);
        $bid = DB::table('auction_product_bids')->insertGetId(['user_id' => $me->id, 'product_id' => $theirs, 'amount' => 5,
            'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($me);

        $this->get(route('product_bids.seller', $theirs))->assertStatus(403);
        $this->post(route('product_bids_destroy.seller', $bid))->assertStatus(403);
        $this->assertDatabaseHas('auction_product_bids', ['id' => $bid]);
    }

    private function chargeTenPercent(): void
    {
        foreach (['vendor_commission_activation' => '1', 'vendor_commission' => '10', 'category_wise_commission' => '0', 'product_manage_by_admin' => '0'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        \Illuminate\Support\Facades\Cache::forget('business_settings');
    }

    /** A sale whose commission has been applied, as when it is paid. */
    private function settledSale(User $seller, string $payment): \App\Models\Order
    {
        $order = \App\Models\Order::findOrFail($this->sale($seller, $payment));
        calculateCommissionAffilationClubPoint($order);
        DB::table('orders')->where('id', $order->id)->update(['payment_status' => 'paid']);

        return $order;
    }

    public function test_cancelling_a_paid_order_returns_the_balance_to_where_it_was(): void
    {
        $this->chargeTenPercent();
        $admin = User::where('user_type', 'admin')->firstOrFail();

        foreach (['cash_on_delivery' => -10.0, 'chapa' => 90.0] as $payment => $applied) {
            foreach (['seller screen', 'admin screen', 'seller app'] as $from) {
                [$me, $shop] = $this->seller();
                $order = $this->settledSale($me, $payment);
                $balance = fn () => (float) DB::table('shops')->where('id', $shop)->value('admin_to_pay');
                $this->assertSame($applied, $balance(), "$payment applied");
                $data = ['order_id' => $order->id, 'status' => 'cancelled'];

                if ($from === 'seller screen') {
                    $this->actingAs($me)->post(route('seller.orders.update_delivery_status'), $data);
                } elseif ($from === 'admin screen') {
                    $this->actingAs($admin)->post(route('orders.update_delivery_status'), $data);
                } else {
                    config(['app.system_key' => 'test-system-key']);
                    \Laravel\Sanctum\Sanctum::actingAs($me);
                    $this->withHeaders(['System-Key' => 'test-system-key'])->postJson('/api/v2/seller/orders/update-delivery-status', $data);
                }
                $this->assertSame('cancelled', DB::table('orders')->where('id', $order->id)->value('delivery_status'), "$payment $from");
                $this->assertSame(0.0, $balance(), "$payment cancelled from the $from");
                $this->app['auth']->forgetGuards();
            }
        }
    }

    public function test_pos_search_by_barcode_stays_within_the_sellers_products(): void
    {
        [$me] = $this->seller();
        [$other] = $this->seller();
        $theirs = $this->product($other);
        DB::table('products')->where('id', $theirs)->update(['barcode' => 'AUDIT-BARCODE', 'published' => 1, 'approved' => 1]);
        DB::table('product_stocks')->insert(['product_id' => $theirs, 'variant' => '', 'price' => 1, 'qty' => 1]);
        $this->actingAs($me);

        $found = \App\Utility\PosUtility::product_search(['category' => null, 'brand' => null, 'keyword' => 'AUDIT-BARCODE']);

        $this->assertCount(0, $found->items());
    }
}
