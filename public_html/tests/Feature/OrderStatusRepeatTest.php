<?php

namespace Tests\Feature;

use App\Models\CommissionHistory;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A delivered or cancelled order is final: sending the same status again
 * (double click, resent form) must not refund or deduct money a second time.
 */
class OrderStatusRepeatTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
        Notification::fake();
    }

    private function makeUser(string $type): User
    {
        $user = new User();
        $user->name = ucfirst($type) . ' ' . uniqid();
        $user->email = $type . '-' . uniqid() . '@example.test';
        $user->password = bcrypt('Secret123!');
        $user->user_type = $type;
        $user->email_verified_at = now();
        $user->balance = 0;
        $user->save();

        return $user;
    }

    /** A paid wallet order of 100 whose seller has already been credited 90. */
    private function makeOrder(array $attributes = []): array
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('customer');

        $shop = new Shop();
        $shop->user_id = $seller->id;
        $shop->name = 'Shop ' . uniqid();
        $shop->slug = 'shop-' . uniqid();
        $shop->verification_status = 1;
        $shop->admin_to_pay = 500;
        $shop->save();

        $order = new Order();
        $order->forceFill(array_merge([
            'user_id' => $buyer->id,
            'seller_id' => $seller->id,
            'code' => 'T-' . uniqid(),
            'date' => time(),
            'shipping_address' => json_encode(['phone' => '0911111111']),
            'payment_type' => 'wallet',
            'payment_status' => 'paid',
            'delivery_status' => 'pending',
            'grand_total' => 100,
            'commission_calculated' => 1,
        ], $attributes))->save();

        $detail = new OrderDetail();
        $detail->forceFill([
            'order_id' => $order->id,
            'seller_id' => $seller->id,
            'product_id' => 0,
            'variation' => '',
            'price' => 100,
            'tax' => 0,
            'shipping_cost' => 0,
            'quantity' => 1,
            'payment_status' => $order->payment_status,
            'delivery_status' => $order->delivery_status,
        ])->save();

        $history = new CommissionHistory();
        $history->forceFill([
            'order_id' => $order->id,
            'order_detail_id' => $detail->id,
            'seller_id' => $seller->id,
            'admin_commission' => 10,
            'seller_earning' => 90,
        ])->save();

        return [$order, $buyer, $seller, $shop];
    }

    private function assertRefundedOnce(User $buyer, Shop $shop): void
    {
        $this->assertEquals(100, $buyer->fresh()->balance);
        $this->assertEquals(410, $shop->fresh()->admin_to_pay);
    }

    public function test_only_the_first_change_to_a_final_status_is_claimed(): void
    {
        [$order] = $this->makeOrder();
        $stale = Order::findOrFail($order->id);

        $this->assertTrue($order->claimDeliveryStatus('delivered'));
        // a request that read the order before the first one finished
        $this->assertFalse($stale->claimDeliveryStatus('delivered'));
        $this->assertSame('delivered', $stale->delivery_status);
        $this->assertFalse($stale->claimDeliveryStatus('cancelled'));
        $this->assertSame('delivered', $order->fresh()->delivery_status);
    }

    public function test_admin_cancelling_twice_pays_out_once(): void
    {
        [$order, $buyer, , $shop] = $this->makeOrder();
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
        $payload = ['order_id' => $order->id, 'status' => 'cancelled'];

        $this->post(route('orders.update_delivery_status'), $payload)->assertOk();
        $this->post(route('orders.update_delivery_status'), $payload)->assertOk();

        $this->assertEquals(100, $buyer->fresh()->balance);
        // the admin path only deducts the shop when the buyer is a seller
        $this->assertEquals(500, $shop->fresh()->admin_to_pay);
    }

    public function test_seller_cancelling_twice_pays_out_once(): void
    {
        [$order, $buyer, $seller, $shop] = $this->makeOrder();
        $this->actingAs($seller);
        $payload = ['order_id' => $order->id, 'status' => 'cancelled'];

        $this->post(route('seller.orders.update_delivery_status'), $payload)->assertOk();
        $this->post(route('seller.orders.update_delivery_status'), $payload)->assertOk();

        $this->assertRefundedOnce($buyer, $shop);
    }

    public function test_seller_api_cancelling_twice_pays_out_once(): void
    {
        [$order, $buyer, $seller] = $this->makeOrder();
        Sanctum::actingAs($seller);
        $payload = ['order_id' => $order->id, 'status' => 'cancelled'];

        foreach ([1, 2] as $attempt) {
            $this->withHeaders(['System-Key' => 'test-system-key'])
                ->postJson('/api/v2/seller/orders/update-delivery-status', $payload)
                ->assertOk()
                ->assertJson(['result' => true]);
        }

        $this->assertEquals(100, $buyer->fresh()->balance);
    }

    public function test_delivery_boy_cannot_deliver_or_change_a_delivered_order_again(): void
    {
        if (!Schema::hasColumn('orders', 'assign_delivery_boy')) {
            $this->markTestSkipped('Delivery boy add-on columns are not installed.');
        }
        $rider = $this->makeUser('delivery_boy');
        [$order] = $this->makeOrder(['delivery_status' => 'delivered', 'assign_delivery_boy' => $rider->id]);
        Sanctum::actingAs($rider);
        $headers = ['System-Key' => 'test-system-key'];

        $this->withHeaders($headers)
            ->postJson('/api/v2/delivery-boy/change-delivery-status', ['order_id' => $order->id, 'status' => 'delivered'])
            ->assertOk();
        $this->withHeaders($headers)
            ->postJson('/api/v2/delivery-boy/change-delivery-status', ['order_id' => $order->id, 'status' => 'cancelled'])
            ->assertStatus(422);

        $this->assertSame('delivered', $order->fresh()->delivery_status);
    }
}
