<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CombinedOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CheckoutConcurrencyAndWalletSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
    }

    private function createTestProduct(User $owner, float $price = 100.0, int $stock = 10): array
    {
        $suffix = uniqid();
        $product = new Product();
        $product->name = 'Concurrency Item ' . $suffix;
        $product->added_by = 'admin';
        $product->user_id = $owner->id;
        $product->category_id = 15;
        $product->photos = '';
        $product->thumbnail_img = '';
        $product->tags = 'test';
        $product->unit_price = $price;
        $product->purchase_price = $price * 0.8;
        $product->unit = 'pc';
        $product->current_stock = $stock;
        $product->published = 1;
        $product->approved = 1;
        $product->digital = 0;
        $product->slug = 'concurrency-item-' . $suffix;
        $product->save();

        $productStock = new ProductStock();
        $productStock->product_id = $product->id;
        $productStock->variant = '';
        $productStock->sku = 'SKU-' . $suffix;
        $productStock->price = $price;
        $productStock->qty = $stock;
        $productStock->save();

        return [$product, $productStock];
    }

    private function createUserWithCart(float $balance, Product $product, int $qty = 1): User
    {
        $suffix = uniqid();
        $user = new User();
        $user->name = 'Test Buyer ' . $suffix;
        $user->email = 'buyer-' . $suffix . '@example.test';
        $user->password = bcrypt('Secret123!');
        $user->user_type = 'customer';
        $user->email_verified_at = now();
        $user->balance = $balance;
        $user->save();

        $address = new Address();
        $address->user_id = $user->id;
        $address->address = 'Bole Road';
        $address->country_id = 69;
        $address->state_id = 1;
        $address->city_id = 1;
        $address->postal_code = '1000';
        $address->phone = '0911000000';
        $address->save();

        $cart = new Cart();
        $cart->owner_id = $product->user_id;
        $cart->user_id = $user->id;
        $cart->address_id = $address->id;
        $cart->product_id = $product->id;
        $cart->variation = '';
        $cart->price = $product->unit_price;
        $cart->tax = 0;
        $cart->shipping_cost = 0;
        $cart->shipping_type = 'home_delivery';
        $cart->discount = 0;
        $cart->quantity = $qty;
        $cart->save();

        return $user;
    }

    public function test_api_wallet_payment_blocks_cross_user_idor(): void
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        [$product, $stock] = $this->createTestProduct($admin, 150.0, 10);

        $victim = $this->createUserWithCart(1000.0, $product, 1);
        $attacker = $this->createUserWithCart(0.0, $product, 1);

        Sanctum::actingAs($attacker);

        $response = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/payments/pay/wallet', [
                'user_id' => $victim->id,
                'payment_type' => 'wallet',
                'amount' => 150,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'result' => false,
                'combined_order_id' => 0,
            ]);

        $this->assertEquals(1000.0, (float) $victim->fresh()->balance);
        $this->assertEquals(0.0, (float) $attacker->fresh()->balance);
        $this->assertEquals(10, (int) $stock->fresh()->qty);
        $this->assertSame(1, Cart::where('user_id', $attacker->id)->count());
    }

    public function test_api_wallet_payment_ignores_tampered_amount_and_debits_order_total(): void
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        [$product, $stock] = $this->createTestProduct($admin, 120.0, 10);
        $buyer = $this->createUserWithCart(500.0, $product, 2);

        Sanctum::actingAs($buyer);

        $response = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/payments/pay/wallet', [
                'user_id' => $buyer->id,
                'payment_type' => 'wallet',
                'amount' => 1, // Attempted underpayment
            ]);

        $response->assertStatus(200)
            ->assertJson(['result' => true]);

        $combinedId = $response->json('combined_order_id');
        $combined = CombinedOrder::findOrFail($combinedId);
        $this->assertEquals(240.0, (float) $combined->grand_total);
        $this->assertEquals(260.0, (float) $buyer->fresh()->balance);
        $this->assertEquals(8, (int) $stock->fresh()->qty);
        $this->assertEquals(8, (int) $product->fresh()->current_stock);
        $this->assertSame(0, Cart::where('user_id', $buyer->id)->count());
    }

    public function test_api_order_store_rolls_back_when_stock_is_insufficient(): void
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        [$product, $stock] = $this->createTestProduct($admin, 100.0, 2);
        $buyer = $this->createUserWithCart(0.0, $product, 5);

        $ordersBefore = Order::count();
        Sanctum::actingAs($buyer);

        $response = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/order/store', [
                'payment_type' => 'cash_on_delivery',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'result' => false,
                'combined_order_id' => 0,
            ]);

        $this->assertSame($ordersBefore, Order::count());
        $this->assertEquals(2, (int) $stock->fresh()->qty);
        $this->assertSame(1, Cart::where('user_id', $buyer->id)->count());
    }

    public function test_earning_points_never_returns_500(): void
    {
        $customer = User::where('user_type', 'customer')->firstOrFail();
        $response = $this->actingAs($customer)->get('/earning-points');
        $this->assertNotSame(500, $response->getStatusCode());
    }

    public function test_checkout_service_generates_unique_order_codes(): void
    {
        $service = app(CheckoutService::class);
        $codes = [];
        for ($i = 0; $i < 1000; $i++) {
            $codes[] = $service->generateOrderCode();
        }
        $this->assertSame(1000, count(array_unique($codes)));
    }
}
