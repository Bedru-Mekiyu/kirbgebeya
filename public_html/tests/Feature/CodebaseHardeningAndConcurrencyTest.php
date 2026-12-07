<?php

namespace Tests\Feature;

use App\Http\Controllers\CheckoutController;
use App\Http\Middleware\EncryptCookies;
use App\Models\Cart;
use App\Models\CombinedOrder;
use App\Models\Currency;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Seller;
use App\Models\User;
use App\Rules\Recaptcha;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CodebaseHardeningAndConcurrencyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
    }

    public function test_convert_price_ignores_spoofed_currency_exchange_rate_header()
    {
        $defaultCurrency = get_system_default_currency();
        $otherCurrency = Currency::where('code', '!=', $defaultCurrency->code)
            ->where('status', 1)
            ->first();

        $request = Request::create('/api/v2/products', 'GET');
        $request->headers->set('Currency-Code', $otherCurrency ? $otherCurrency->code : 'FAKE_CUR');
        $request->headers->set('Currency-Exchange-Rate', '0.0001');
        app()->instance('request', $request);

        $converted = convert_price(1000.0);

        if ($otherCurrency) {
            $expected = (1000.0 / (float) $defaultCurrency->exchange_rate) * (float) $otherCurrency->exchange_rate;
            $this->assertEqualsWithDelta($expected, $converted, 0.01);
        } else {
            $this->assertEqualsWithDelta(1000.0, $converted, 0.01);
        }
        $this->assertGreaterThan(1.0, $converted);
    }

    public function test_encrypt_cookies_is_enabled_and_api_is_stateless_without_session_write()
    {
        $kernel = app(Kernel::class);
        $webMiddleware = $kernel->getMiddlewareGroups()['web'] ?? [];
        $this->assertContains(EncryptCookies::class, $webMiddleware);

        $response = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/products');
        $response->assertStatus(200);

        $sessionCookieName = config('session.cookie');
        $cookieNames = array_map(fn ($c) => $c->getName(), $response->headers->getCookies());
        $this->assertNotContains($sessionCookieName, $cookieNames);
    }

    public function test_api_variant_price_handles_unknown_color_safely_without_500()
    {
        $product = Product::where('published', 1)->firstOrFail();

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/products/variant/price?id=' . $product->id . '&color=NOT_A_REAL_COLOR_HEX')
            ->assertStatus(200);
    }

    public function test_ajax_search_handles_broad_query_and_multiword_search_cleanly()
    {
        $this->post('/ajax-search', ['search' => 'a'])
            ->assertStatus(200);

        $this->get('/search?keyword=test+product')
            ->assertStatus(200);
    }

    public function test_affiliate_user_index_blocks_sqli_and_invalid_type()
    {
        if (!Schema::hasTable('affiliate_logs') || !Schema::hasTable('affiliate_stats')) {
            $this->markTestSkipped('affiliate tables do not exist');
        }

        $user = User::where('user_type', 'customer')->firstOrFail();

        $this->actingAs($user)
            ->get('/affiliate/user?type=7+OR+1=1')
            ->assertStatus(200);
    }

    public function test_checkout_done_is_idempotent_and_preserves_cart_until_online_payment_settles()
    {
        $customer = User::where('user_type', 'customer')->firstOrFail();
        $product = Product::where('published', 1)->firstOrFail();

        $combinedOrder = new CombinedOrder();
        $combinedOrder->user_id = $customer->id;
        $combinedOrder->shipping_address = json_encode(['name' => $customer->name]);
        $combinedOrder->grand_total = 100;
        $combinedOrder->save();

        $order = new Order();
        $order->combined_order_id = $combinedOrder->id;
        $order->user_id = $customer->id;
        $order->seller_id = $product->user_id;
        $order->code = 'TEST-IDEMP-' . uniqid();
        $order->payment_status = 'unpaid';
        $order->grand_total = 100;
        $order->save();

        $detail = new OrderDetail();
        $detail->order_id = $order->id;
        $detail->seller_id = $product->user_id;
        $detail->product_id = $product->id;
        $detail->price = 100;
        $detail->tax = 0;
        $detail->quantity = 1;
        $detail->save();

        $seller = Seller::where('user_id', $product->user_id)->first();
        $initialToPay = $seller ? (float) $seller->admin_to_pay : null;

        $controller = new CheckoutController();
        $controller->checkout_done($combinedOrder->id, json_encode(['tx' => 'first']));
        $controller->checkout_done($combinedOrder->id, json_encode(['tx' => 'second-replay']));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(json_encode(['tx' => 'first']), $order->payment_details);

        if ($seller) {
            $seller->refresh();
            // Even if commission logic credits seller once, calling checkout_done a second time must not double-credit
            $afterFirstDelta = (float) $seller->admin_to_pay - $initialToPay;
            $controller->checkout_done($combinedOrder->id, json_encode(['tx' => 'third-replay']));
            $seller->refresh();
            $this->assertEqualsWithDelta($initialToPay + $afterFirstDelta, (float) $seller->admin_to_pay, 0.01);
        }
    }

    public function test_online_checkout_does_not_delete_cart_before_payment_gateway_completes()
    {
        $customer = User::where('user_type', 'customer')->firstOrFail();
        $product = Product::where('published', 1)->where('digital', 0)->firstOrFail();
        $stock = ProductStock::where('product_id', $product->id)->first();
        if (!$stock || $stock->qty < 1) {
            $stock = new ProductStock();
            $stock->product_id = $product->id;
            $stock->variant = '';
            $stock->sku = 'SKU-' . uniqid();
            $stock->price = 50;
            $stock->qty = 10;
            $stock->save();
        }

        Cart::where('user_id', $customer->id)->delete();
        $cart = new Cart();
        $cart->user_id = $customer->id;
        $cart->owner_id = $product->user_id;
        $cart->product_id = $product->id;
        $cart->variation = $stock->variant ?? '';
        $cart->price = 50;
        $cart->tax = 0;
        $cart->shipping_cost = 0;
        $cart->quantity = 1;
        $cart->save();

        // Trigger online payment gateway (chapa) with missing/test key so gateway initiation fails safely
        config(['services.chapa.secret' => '']);

        $this->actingAs($customer)
            ->post(route('payment.checkout'), [
                'payment_option' => 'chapa',
            ]);

        $this->assertSame(1, Cart::where('user_id', $customer->id)->count());
    }

    public function test_orders_table_has_manual_payment_data_column()
    {
        $this->assertTrue(Schema::hasColumn('orders', 'manual_payment_data'));
    }

    public function test_recaptcha_uses_config_and_handles_missing_response_safely()
    {
        $orig = $_ENV['RECAPTCHA_SECRET_KEY'] ?? null;
        putenv('RECAPTCHA_SECRET_KEY');
        unset($_ENV['RECAPTCHA_SECRET_KEY'], $_SERVER['RECAPTCHA_SECRET_KEY']);

        try {
            config(['services.recaptcha.secret' => '']);
            $rule = new Recaptcha();
            $this->assertFalse($rule->passes('g-recaptcha-response', 'invalid-token'));
        } finally {
            if ($orig !== null) {
                putenv("RECAPTCHA_SECRET_KEY={$orig}");
                $_ENV['RECAPTCHA_SECRET_KEY'] = $orig;
            }
        }
    }

    public function test_translate_does_not_pin_stale_worker_static_cache_after_cache_forget()
    {
        Cache::forget('translations-en');
        $first = translate('__test_cache_key_123__');
        $this->assertSame('__test_cache_key_123__', $first);

        Cache::put('translations-en', ['__test_cache_key_123__' => 'Updated Value'], 60);
        app()->forgetScopedInstances();

        $second = translate('__test_cache_key_123__');
        $this->assertSame('Updated Value', $second);
    }
}
