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
        [$me] = $this->seller();
        $order = $this->sale($me, 'cash_on_delivery');
        $set = fn ($status) => $this->actingAs($me)->post(route('seller.orders.update_payment_status'), ['order_id' => $order, 'status' => $status]);

        $set('paid')->assertOk();
        $this->assertSame('paid', $this->paymentStatus($order));
        $set('unpaid');
        $this->assertSame('paid', $this->paymentStatus($order), 'a paid order was switched back');
    }

    public function test_a_seller_cannot_invent_a_delivery_status(): void
    {
        [$me] = $this->seller();
        $order = $this->sale($me, 'cash_on_delivery');

        $this->actingAs($me)->postJson(route('seller.orders.update_delivery_status'), ['order_id' => $order, 'status' => 'teleported'])
            ->assertStatus(422);
        $this->assertSame('pending', DB::table('orders')->where('id', $order)->value('delivery_status'));
    }
}
