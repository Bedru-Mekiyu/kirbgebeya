<?php

namespace Tests\Feature;

use App\Http\Controllers\AffiliateController;
use App\Http\Controllers\CommissionController;
use App\Models\Address;
use App\Models\AffiliateOption;
use App\Models\AffiliateStats;
use App\Models\BusinessSetting;
use App\Models\Cart;
use App\Models\CombinedOrder;
use App\Models\CommissionHistory;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Seller;
use App\Models\Shop;
use App\Models\User;
use App\Models\Wishlist;
use App\Notifications\AppEmailVerificationNotification;
use App\Notifications\EmailVerificationNotification;
use App\Notifications\OrderNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthCartCheckoutConcurrencyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
    }

    private function createSellerWithShop(): array
    {
        $suffix = uniqid();
        $user = new User();
        $user->name = 'Seller ' . $suffix;
        $user->email = 'seller-' . $suffix . '@example.test';
        $user->password = bcrypt('Secret123!');
        $user->user_type = 'seller';
        $user->email_verified_at = now();
        $user->save();

        $shop = new Shop();
        $shop->user_id = $user->id;
        $shop->name = 'Shop ' . $suffix;
        $shop->slug = 'shop-' . $suffix;
        $shop->verification_status = 1;
        $shop->admin_to_pay = 0;
        $shop->shipping_cost = 25;
        $shop->save();

        $seller = new Seller();
        $seller->user_id = $user->id;
        $seller->verification_status = 1;
        $seller->num_of_sale = 0;
        $seller->save();

        return [$user, $shop, $seller];
    }

    private function createBuyer(): array
    {
        $suffix = uniqid();
        $user = new User();
        $user->name = 'Buyer ' . $suffix;
        $user->email = 'buyer-' . $suffix . '@example.test';
        $user->password = bcrypt('Secret123!');
        $user->user_type = 'customer';
        $user->email_verified_at = now();
        $user->balance = 5000;
        $user->save();

        $address = new Address();
        $address->user_id = $user->id;
        $address->address = 'Bole Subcity';
        $address->country_id = 69;
        $address->state_id = 1;
        $address->city_id = 1;
        $address->postal_code = '1000';
        $address->phone = '0911111111';
        $address->save();

        return [$user, $address];
    }

    private function createProductForUser(User $owner, float $price = 100.0, int $stock = 20): array
    {
        $suffix = uniqid();
        $product = new Product();
        $product->name = 'Item ' . $suffix;
        $product->added_by = $owner->user_type === 'seller' ? 'seller' : 'admin';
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
        $product->shipping_cost = 10;
        $product->slug = 'item-' . $suffix;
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

    private function addCartRow(User $buyer, Address $address, Product $product, int $qty = 1): Cart
    {
        $cart = new Cart();
        $cart->owner_id = $product->user_id;
        $cart->user_id = $buyer->id;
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

        return $cart;
    }

    public function test_get_user_cart_and_shipping_cost_avoid_n_plus_one_queries(): void
    {
        [$seller1] = $this->createSellerWithShop();
        [$seller2] = $this->createSellerWithShop();
        [$buyer, $address] = $this->createBuyer();

        for ($i = 0; $i < 3; $i++) {
            [$p1] = $this->createProductForUser($seller1, 100 + $i, 10);
            [$p2] = $this->createProductForUser($seller2, 200 + $i, 10);
            $this->addCartRow($buyer, $address, $p1, 1);
            $this->addCartRow($buyer, $address, $p2, 2);
        }

        $this->actingAs($buyer);
        forget_user_cart_cache($buyer->id);

        // First call warms request-scoped cart and product cache
        $carts = get_user_cart();
        $this->assertCount(6, $carts);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $cachedAgain = get_user_cart();
        $this->assertCount(6, $cachedAgain);

        $shippingInfo = ['country_id' => $address->country_id, 'city_id' => $address->city_id];
        getShippingCost($cachedAgain, 0, $shippingInfo);
        getShippingCost($cachedAgain, 5, $shippingInfo);

        $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();

        $this->assertStringNotContainsString('from `carts`', $queries);
        $this->assertStringNotContainsString('from `products`', $queries);
    }

    public function test_cart_model_hooks_and_forget_helper_invalidate_request_cache(): void
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        [$buyer, $address] = $this->createBuyer();
        [$product1] = $this->createProductForUser($admin, 50, 10);
        [$product2] = $this->createProductForUser($admin, 75, 10);

        $this->actingAs($buyer);
        $this->addCartRow($buyer, $address, $product1, 1);

        $first = get_user_cart();
        $this->assertCount(1, $first);

        // Adding a new Cart model triggers saved() -> forget_user_cart_cache()
        $this->addCartRow($buyer, $address, $product2, 2);
        $second = get_user_cart();
        $this->assertCount(2, $second);

        // Bulk delete requires explicit forget_user_cart_cache()
        Cart::where('user_id', $buyer->id)->delete();
        forget_user_cart_cache($buyer->id);
        $third = get_user_cart();
        $this->assertCount(0, $third);
    }

    public function test_api_order_store_multi_seller_atomic_and_rollback_on_partial_stock_shortage(): void
    {
        [$seller1, , $sellerRecord1] = $this->createSellerWithShop();
        [$seller2, , $sellerRecord2] = $this->createSellerWithShop();
        [$buyer, $address] = $this->createBuyer();

        [$p1, $stock1] = $this->createProductForUser($seller1, 100, 5);
        [$p2, $stock2] = $this->createProductForUser($seller2, 200, 1);

        // Add seller2 first, seller1 second, and request more than stock2
        $this->addCartRow($buyer, $address, $p2, 2);
        $this->addCartRow($buyer, $address, $p1, 2);

        Sanctum::actingAs($buyer);

        $failRes = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/order/store', ['payment_type' => 'cash_on_delivery']);

        $failRes->assertStatus(200)->assertJson(['result' => false, 'combined_order_id' => 0]);
        $this->assertSame(5, (int) $stock1->fresh()->qty);
        $this->assertSame(1, (int) $stock2->fresh()->qty);
        $this->assertSame(2, Cart::where('user_id', $buyer->id)->count());

        // Fix cart quantity so both succeed atomically across sellers
        Cart::where('user_id', $buyer->id)->where('product_id', $p2->id)->update(['quantity' => 1]);

        $okRes = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/order/store', ['payment_type' => 'cash_on_delivery']);

        $okRes->assertStatus(200)->assertJson(['result' => true]);
        $combinedId = (int) $okRes->json('combined_order_id');
        $this->assertGreaterThan(0, $combinedId);

        $combined = CombinedOrder::with('orders')->findOrFail($combinedId);
        $this->assertCount(2, $combined->orders);
        $this->assertSame(3, (int) $stock1->fresh()->qty);
        $this->assertSame(0, (int) $stock2->fresh()->qty);
        $this->assertSame(2, (int) $sellerRecord1->fresh()->num_of_sale);
        $this->assertSame(1, (int) $sellerRecord2->fresh()->num_of_sale);
        $this->assertSame(0, Cart::where('user_id', $buyer->id)->count());
    }

    public function test_commission_and_affiliate_stats_updates_are_atomic(): void
    {
        [$sellerUser, $shop] = $this->createSellerWithShop();
        [$buyer] = $this->createBuyer();
        [$product] = $this->createProductForUser($sellerUser, 100, 10);

        $vendorComm = BusinessSetting::where('type', 'vendor_commission_activation')->first() ?? new BusinessSetting();
        $vendorComm->type = 'vendor_commission_activation';
        $vendorComm->value = '1';
        $vendorComm->save();

        $rate = BusinessSetting::where('type', 'vendor_commission')->first() ?? new BusinessSetting();
        $rate->type = 'vendor_commission';
        $rate->value = '10';
        $rate->save();

        Cache::forget('business_settings_map_v1');
        app()->forgetScopedInstances();

        $combined = new CombinedOrder();
        $combined->user_id = $buyer->id;
        $combined->grand_total = 200;
        $combined->save();

        $order = new Order();
        $order->combined_order_id = $combined->id;
        $order->user_id = $buyer->id;
        $order->seller_id = $sellerUser->id;
        $order->payment_type = 'chapa';
        $order->payment_status = 'paid';
        $order->coupon_discount = 0;
        $order->grand_total = 200;
        $order->code = 'COMM-' . uniqid();
        $order->date = time();
        $order->save();

        $detail = new OrderDetail();
        $detail->order_id = $order->id;
        $detail->seller_id = $sellerUser->id;
        $detail->product_id = $product->id;
        $detail->price = 200;
        $detail->tax = 0;
        $detail->shipping_cost = 0;
        $detail->quantity = 2;
        $detail->save();

        (new CommissionController())->calculateCommission($order);

        $this->assertEquals(180.0, (float) $shop->fresh()->admin_to_pay);
        $this->assertSame('paid', $detail->fresh()->payment_status);
        $this->assertSame(1, CommissionHistory::where('order_id', $order->id)->count());

        // Affiliate stats atomic increment
        $affController = new AffiliateController();
        $affController->processAffiliateStats($sellerUser->id, 1, 2, 0, 0);
        $affController->processAffiliateStats($sellerUser->id, 3, 1, 1, 0);

        $rows = AffiliateStats::where('affiliate_user_id', $sellerUser->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame(4, (int) $rows->first()->no_of_click);
        $this->assertSame(3, (int) $rows->first()->no_of_order_item);
        $this->assertSame(1, (int) $rows->first()->no_of_delivered);
    }

    public function test_auth_api_signup_creates_single_token_and_verification_notifications_are_queued(): void
    {
        $this->assertTrue(is_subclass_of(AppEmailVerificationNotification::class, ShouldQueue::class));
        $this->assertTrue(is_subclass_of(EmailVerificationNotification::class, ShouldQueue::class));

        Notification::fake();

        $email = 'signup-' . uniqid() . '@example.test';
        $res = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/auth/signup', [
                'name' => 'Concurrent User',
                'email_or_phone' => $email,
                'register_by' => 'email',
                'password' => 'Secret123!',
                'password_confirmation' => 'Secret123!',
            ]);

        $res->assertStatus(200)->assertJson(['result' => true]);
        $userId = (int) $res->json('user.id');
        $this->assertGreaterThan(0, $userId);
        $this->assertSame(1, PersonalAccessToken::where('tokenable_id', $userId)->count());
    }

    public function test_auth_api_rate_limiter_keys_by_identifier_and_allows_shared_nat_ceiling(): void
    {
        $limiter = RateLimiter::limiter('auth-api');
        $this->assertIsCallable($limiter);

        $req = Request::create('/api/v2/auth/login', 'POST', [
            'email' => 'UserA@example.test',
        ], [], [], ['REMOTE_ADDR' => '198.51.100.10']);

        $limits = $limiter($req);
        $this->assertIsArray($limits);
        $this->assertCount(2, $limits);
        $this->assertLessThan($limits[1]->maxAttempts, $limits[0]->maxAttempts);
        $this->assertNotSame($limits[0]->key, $limits[1]->key);
    }

    public function test_wishlist_count_and_unread_notifications_helpers_memoize_queries(): void
    {
        [$buyer] = $this->createBuyer();
        $admin = User::where('user_type', 'admin')->firstOrFail();
        [$product] = $this->createProductForUser($admin, 90, 5);

        Wishlist::create([
            'user_id' => $buyer->id,
            'product_id' => $product->id,
        ]);

        $buyer->notifyNow(new OrderNotification([
            'order_id' => 123,
            'order_code' => 'ORD-TEST',
            'user_id' => $buyer->id,
            'seller_id' => $admin->id,
            'status' => 'placed',
        ]));

        $this->actingAs($buyer);
        app()->forgetInstance('kirb_user_wishlist_count_' . $buyer->id);
        app()->forgetInstance('kirb_user_unread_notif_' . $buyer->id . '_10');

        $this->assertSame(1, get_user_wishlist_count());
        $summary = get_user_unread_notifications_summary(10);
        $this->assertSame(1, $summary['count']);
        $this->assertCount(1, $summary['items']);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->assertSame(1, get_user_wishlist_count());
        $summaryAgain = get_user_unread_notifications_summary(10);
        $this->assertSame(1, $summaryAgain['count']);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries);
    }
}
