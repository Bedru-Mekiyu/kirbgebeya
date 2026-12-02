<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Cart;
use App\Models\Conversation;
use App\Models\CustomerProduct;
use App\Models\Message;
use App\Models\Order;
use App\Models\Product;
use App\Models\Upload;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiV2IdorAndAuthSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private array $createdFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $path) {
            if (file_exists($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_digital_product_download_requires_paid_purchase_or_ownership()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $seller = User::where('email', 'seller@example.com')->firstOrFail();

        $dir = public_path('uploads/all');
        File::ensureDirectoryExists($dir);
        $relPath = 'uploads/all/test-secret-ebook-' . uniqid() . '.txt';
        $fullPath = public_path($relPath);
        file_put_contents($fullPath, 'PAID-EBOOK-CONTENT');
        $this->createdFiles[] = $fullPath;

        $upload = new Upload();
        $upload->file_original_name = 'secret-ebook';
        $upload->file_name = $relPath;
        $upload->user_id = $seller->id;
        $upload->extension = 'txt';
        $upload->type = 'document';
        $upload->file_size = 18;
        $upload->save();

        $product = Product::firstOrFail()->replicate();
        $product->name = 'Paid Digital Test Product';
        $product->slug = 'paid-digital-test-' . uniqid();
        $product->user_id = $seller->id;
        $product->digital = 1;
        $product->file_name = (string) $upload->id;
        $product->save();

        // Customer who never purchased must be denied (403)
        Sanctum::actingAs($customer);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/purchased-products/download/' . $product->id)
            ->assertStatus(403)
            ->assertJson(['result' => false]);

        // Product owner (seller) can download
        Sanctum::actingAs($seller);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->get('/api/v2/purchased-products/download/' . $product->id)
            ->assertStatus(200);
    }

    public function test_chat_messages_endpoint_blocks_non_participants()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $conversation = new Conversation();
        $conversation->sender_id = $seller->id;
        $conversation->receiver_id = $admin->id;
        $conversation->title = 'Private Seller-Admin Thread';
        $conversation->save();

        $msg = new Message();
        $msg->conversation_id = $conversation->id;
        $msg->user_id = $seller->id;
        $msg->message = 'Confidential payout details';
        $msg->save();

        Sanctum::actingAs($customer);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/chat/messages/' . $conversation->id)
            ->assertStatus(403)
            ->assertJson(['result' => false]);

        Sanctum::actingAs($seller);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/chat/messages/' . $conversation->id)
            ->assertStatus(200)
            ->assertJsonFragment(['message' => 'Confidential payout details']);
    }

    public function test_classified_product_update_and_status_enforce_ownership()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $seller = User::where('email', 'seller@example.com')->firstOrFail();

        $cp = new CustomerProduct();
        $cp->name = 'Owner Classified Item';
        $cp->user_id = $seller->id;
        $cp->status = 1;
        $cp->published = 1;
        $cp->unit_price = 500;
        $cp->slug = 'owner-classified-' . uniqid();
        $cp->save();

        Sanctum::actingAs($customer);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/classified/update/' . $cp->id, [
                'name' => 'Hijacked Name',
                'lang' => 'en',
                'tags' => [null],
                'slug' => 'hijacked',
            ])->assertStatus(403);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/classified/change-status/' . $cp->id, [
                'status' => 0,
            ])->assertStatus(403);

        $fresh = CustomerProduct::findOrFail($cp->id);
        $this->assertSame((int) $seller->id, (int) $fresh->user_id);
        $this->assertSame('Owner Classified Item', $fresh->name);
        $this->assertSame(1, (int) $fresh->status);
    }

    public function test_delivery_boy_endpoints_block_non_delivery_boy_users()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $order = Order::firstOrFail();
        $originalPaymentStatus = $order->payment_status;

        Sanctum::actingAs($customer);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/delivery-boy/dashboard-summary/' . $customer->id)
            ->assertStatus(403);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/delivery-boy/change-delivery-status', [
                'order_id' => $order->id,
                'delivery_boy_id' => $customer->id,
                'status' => 'delivered',
            ])->assertStatus(403);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/delivery-boy/cancel-request/' . $order->id)
            ->assertStatus(403);

        $freshOrder = Order::findOrFail($order->id);
        $this->assertSame($originalPaymentStatus, $freshOrder->payment_status);
    }

    public function test_wishlist_resource_requires_auth_and_ignores_spoofed_user_id()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        $product = Product::firstOrFail();

        // Guest cannot add to wishlist
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/wishlists', [
                'user_id' => $customer->id,
                'product_id' => $product->id,
            ])->assertStatus(401);

        // Authenticated seller cannot add to customer's wishlist by spoofing user_id
        Sanctum::actingAs($seller);
        $beforeCustomerWishlist = Wishlist::where('user_id', $customer->id)->count();
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/wishlists', [
                'user_id' => $customer->id,
                'product_id' => $product->id,
            ])->assertStatus(201);

        $this->assertSame($beforeCustomerWishlist, Wishlist::where('user_id', $customer->id)->count());
    }

    public function test_cart_shipping_and_address_endpoints_prevent_unauthenticated_user_id_idor()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        $product = Product::firstOrFail();

        $customerCart = Cart::create([
            'user_id' => $customer->id,
            'owner_id' => $product->user_id,
            'product_id' => $product->id,
            'variation' => '',
            'price' => $product->unit_price,
            'tax' => 0,
            'shipping_cost' => 0,
            'quantity' => 1,
        ]);

        $guestCart = Cart::create([
            'user_id' => null,
            'temp_user_id' => 'guest-secret-token-123',
            'owner_id' => $product->user_id,
            'product_id' => $product->id,
            'variation' => '',
            'price' => $product->unit_price,
            'tax' => 0,
            'shipping_cost' => 0,
            'quantity' => 1,
        ]);

        // Unauthenticated requests targeting a user's user_id must be rejected (403)
        foreach ([
            '/api/v2/cart-summary',
            '/api/v2/cart-count',
            '/api/v2/carts',
            '/api/v2/carts/add',
            '/api/v2/update-address-in-cart',
            '/api/v2/update-shipping-type-in-cart',
            '/api/v2/delivery-info',
            '/api/v2/carriers',
        ] as $endpoint) {
            $this->withHeaders(['System-Key' => 'test-system-key'])
                ->postJson($endpoint, ['user_id' => $customer->id, 'id' => $product->id, 'quantity' => 1])
                ->assertStatus(403);
        }

        // Unauthenticated process cannot mutate customer's cart ID
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/carts/process', [
                'cart_ids' => (string) $customerCart->id,
                'cart_quantities' => '9',
            ])->assertStatus(403);
        $this->assertSame(1, (int) Cart::findOrFail($customerCart->id)->quantity);

        // Unauthenticated delete without matching temp_user_id cannot delete guest cart
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->deleteJson('/api/v2/carts/' . $guestCart->id)
            ->assertStatus(403);
        $this->assertNotNull(Cart::find($guestCart->id));

        // Unauthenticated coupon-apply returns 401 instead of 500
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/coupon-apply', ['coupon_code' => 'TEST'])
            ->assertStatus(401);

        // Authenticated seller cannot bind customer's address_id to seller's cart
        $customerAddress = Address::where('user_id', $customer->id)->first();
        if ($customerAddress) {
            Sanctum::actingAs($seller);
            $this->withHeaders(['System-Key' => 'test-system-key'])
                ->postJson('/api/v2/update-address-in-cart', [
                    'user_id' => $seller->id,
                    'address_id' => $customerAddress->id,
                ])->assertStatus(404);
        }

        // Invalid payment_option in online-pay/init returns 400
        Sanctum::actingAs($customer);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/online-pay/init?payment_option=HomeController')
            ->assertStatus(400);
    }
}
