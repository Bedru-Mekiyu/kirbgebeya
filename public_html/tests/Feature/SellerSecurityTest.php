<?php

namespace Tests\Feature;

use App\Models\AuctionProductBid;
use App\Models\Conversation;
use App\Models\Coupon;
use App\Models\Message;
use App\Models\Order;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SellerSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
    }

    private function sellerHeaders(): array
    {
        return ['System-Key' => 'test-system-key'];
    }

    public function test_non_seller_cannot_access_seller_api_endpoints()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        Sanctum::actingAs($customer);

        $this->withHeaders($this->sellerHeaders())
            ->getJson('/api/v2/seller/products/all')
            ->assertStatus(403)
            ->assertJson(['result' => false]);

        $this->withHeaders($this->sellerHeaders())
            ->postJson('/api/v2/seller/orders/update-payment-status', [
                'order_id' => 1,
                'status' => 'paid',
            ])
            ->assertStatus(403)
            ->assertJson(['result' => false]);

        $this->withHeaders($this->sellerHeaders())
            ->getJson('/api/v2/seller/coupon/all')
            ->assertStatus(403)
            ->assertJson(['result' => false]);
    }

    public function test_seller_cannot_take_over_admin_profile_or_mutate_foreign_web_resources()
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        $seller->email_verified_at = $seller->email_verified_at ?? now();
        $seller->save();

        $originalAdminPassword = $admin->password;
        $originalAdminName = $admin->name;

        $foreignProduct = Product::where('user_id', '!=', $seller->id)->firstOrFail();
        $originalPublished = $foreignProduct->published;
        $originalFeatured = $foreignProduct->seller_featured;

        $adminCoupon = new Coupon();
        $adminCoupon->user_id = $admin->id;
        $adminCoupon->type = 'cart_base';
        $adminCoupon->code = 'ADM' . uniqid();
        $adminCoupon->details = '{}';
        $adminCoupon->discount = 10;
        $adminCoupon->discount_type = 'percent';
        $adminCoupon->start_date = time();
        $adminCoupon->end_date = time() + 86400;
        $adminCoupon->save();

        $this->actingAs($seller)
            ->post('/seller/profile/update/' . $admin->id, [
                'name' => 'Hacked Admin',
                'new_password' => 'pwned12345',
                'confirm_password' => 'pwned12345',
            ])
            ->assertStatus(403);

        $admin->refresh();
        $this->assertSame($originalAdminName, $admin->name);
        $this->assertSame($originalAdminPassword, $admin->password);
        $this->assertFalse(Hash::check('pwned12345', $admin->password));

        $this->actingAs($seller)
            ->post('/seller/products/published', ['id' => $foreignProduct->id, 'status' => $originalPublished ? 0 : 1])
            ->assertStatus(403);

        $this->actingAs($seller)
            ->post('/seller/products/seller/featured', ['id' => $foreignProduct->id, 'status' => $originalFeatured ? 0 : 1])
            ->assertStatus(403);

        $this->actingAs($seller)
            ->post('/seller/coupon/destroy/' . $adminCoupon->id)
            ->assertStatus(403);

        $foreignProduct->refresh();
        $this->assertSame($originalPublished, $foreignProduct->published);
        $this->assertSame($originalFeatured, $foreignProduct->seller_featured);
        $this->assertNotNull(Coupon::find($adminCoupon->id));
    }

    public function test_seller_cannot_modify_foreign_orders_refunds_or_conversations()
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        $seller->email_verified_at = $seller->email_verified_at ?? now();
        $seller->save();

        $foreignOrder = new Order();
        $foreignOrder->user_id = $customer->id;
        $foreignOrder->seller_id = $admin->id;
        $foreignOrder->shipping_address = json_encode(['phone' => '+251900000000']);
        $foreignOrder->payment_type = 'cash_on_delivery';
        $foreignOrder->payment_status = 'unpaid';
        $foreignOrder->delivery_status = 'pending';
        $foreignOrder->grand_total = 500;
        $foreignOrder->code = 'SEC-' . uniqid();
        $foreignOrder->date = time();
        $foreignOrder->save();

        if (Schema::hasTable('refund_requests')) {
            $foreignRefund = new RefundRequest();
            $foreignRefund->user_id = $customer->id;
            $foreignRefund->order_id = $foreignOrder->id;
            $foreignRefund->order_detail_id = 0;
            $foreignRefund->seller_id = $admin->id;
            $foreignRefund->seller_approval = 0;
            $foreignRefund->admin_approval = 0;
            $foreignRefund->refund_amount = 500;
            $foreignRefund->refund_status = 0;
            $foreignRefund->save();
        } else {
            $foreignRefund = null;
        }

        $foreignConversation = new Conversation();
        $foreignConversation->sender_id = $customer->id;
        $foreignConversation->receiver_id = $admin->id;
        $foreignConversation->title = 'Admin Inquiry';
        $foreignConversation->save();

        // Seed a conversation owned by the attacker seller to test Conversation::find()->where() bug bypass
        $ownConversation = new Conversation();
        $ownConversation->sender_id = $customer->id;
        $ownConversation->receiver_id = $seller->id;
        $ownConversation->title = 'Seller Inquiry';
        $ownConversation->save();

        Sanctum::actingAs($seller);

        $this->withHeaders($this->sellerHeaders())
            ->postJson('/api/v2/seller/orders/update-payment-status', [
                'order_id' => $foreignOrder->id,
                'status' => 'paid',
            ])
            ->assertStatus(403);

        $this->withHeaders($this->sellerHeaders())
            ->postJson('/api/v2/seller/orders/update-delivery-status', [
                'order_id' => $foreignOrder->id,
                'status' => 'delivered',
            ])
            ->assertStatus(403);

        if ($foreignRefund) {
            $this->withHeaders($this->sellerHeaders())
                ->postJson('/api/v2/seller/refunds/reject', [
                    'refund_id' => $foreignRefund->id,
                    'reject_reason' => 'Tampered reason',
                ])
                ->assertStatus(403);

            $foreignRefund->refresh();
            $this->assertNull($foreignRefund->reject_reason);
        }

        $this->withHeaders($this->sellerHeaders())
            ->postJson('/api/v2/seller/conversations/message/store', [
                'conversation_id' => $foreignConversation->id,
                'message' => 'Injected message',
            ])
            ->assertStatus(403);

        $this->actingAs($seller)
            ->post('/seller/orders/update_payment_status', [
                'order_id' => $foreignOrder->id,
                'status' => 'paid',
            ])
            ->assertStatus(403);

        $foreignOrder->refresh();
        $this->assertSame('unpaid', $foreignOrder->payment_status);
        $this->assertSame('pending', $foreignOrder->delivery_status);
        $this->assertSame(0, Message::where('conversation_id', $foreignConversation->id)->count());
    }

    public function test_seller_cannot_edit_or_delete_foreign_digital_wholesale_or_auction_resources()
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $seller = User::where('email', 'seller@example.com')->firstOrFail();

        $foreignProduct = Product::where('user_id', '!=', $seller->id)->firstOrFail();

        Sanctum::actingAs($seller);

        $this->withHeaders($this->sellerHeaders())
            ->getJson('/api/v2/seller/digital-products/edit/' . $foreignProduct->id)
            ->assertStatus(403);

        $this->withHeaders($this->sellerHeaders())
            ->getJson('/api/v2/seller/digital-products/destroy/' . $foreignProduct->id)
            ->assertStatus(403);

        $this->withHeaders($this->sellerHeaders())
            ->getJson('/api/v2/seller/wholesale-product/edit/' . $foreignProduct->id)
            ->assertStatus(403);

        $this->withHeaders($this->sellerHeaders())
            ->getJson('/api/v2/seller/wholesale-product/destroy/' . $foreignProduct->id)
            ->assertStatus(403);

        $this->withHeaders($this->sellerHeaders())
            ->getJson('/api/v2/seller/auction-products/edit/' . $foreignProduct->id)
            ->assertStatus(403);

        if (Schema::hasTable('auction_product_bids')) {
            $bid = new AuctionProductBid();
            $bid->product_id = $foreignProduct->id;
            $bid->user_id = $customer->id;
            $bid->amount = 1500;
            $bid->save();

            $this->withHeaders($this->sellerHeaders())
                ->getJson('/api/v2/seller/auction-product-bids/destroy/' . $bid->id)
                ->assertStatus(403);

            $this->assertNotNull(AuctionProductBid::find($bid->id));
        }

        $this->assertNotNull(Product::find($foreignProduct->id));
    }
}
