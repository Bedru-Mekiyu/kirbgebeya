<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\AppEmailVerificationNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\MakesSellers;
use Tests\TestCase;

/** KG-01 and KG-03 to KG-06 of the audit of 2026-12-17: money, quantities, prices and descriptions. */
class MoneyAndAccessSecurityTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;

    private const API = ['System-Key' => 'test-system-key'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
        Mail::fake();
        Notification::fake();
        DB::table('business_settings')->where('type', 'minimum_order_amount_check')->update(['value' => 0]);
        DB::table('addons')->where('unique_identifier', 'seller_subscription')->update(['activated' => 0]);
        $this->forgetSettings();
    }

    private function forgetSettings(): void
    {
        Cache::flush();
        app()->forgetInstance('kirb_business_settings_map');
        app()->forgetInstance('kirb_addons_map');
    }

    private function setting(string $type, $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        $this->forgetSettings();
    }

    private function user(array $with = []): User
    {
        $user = User::create(['name' => 'Audit user', 'email' => 'audit-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill($with + ['user_type' => 'customer', 'email_verified_at' => now()])->save();

        return $user->fresh();
    }

    private function admin(): User
    {
        return User::where('user_type', 'admin')->firstOrFail();
    }

    private function putInCart(User $user, int $product, int $quantity = 1, array $with = []): int
    {
        $address = DB::table('addresses')->insertGetId(['user_id' => $user->id, 'address' => 'Audit', 'country_id' => 1, 'state_id' => 1,
            'city_id' => 1, 'phone' => '1', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('carts')->insertGetId($with + ['user_id' => $user->id, 'owner_id' => Product::find($product)->user_id,
            'product_id' => $product, 'variation' => '', 'price' => 100, 'tax' => 0, 'shipping_cost' => 0, 'discount' => 0,
            'quantity' => $quantity, 'address_id' => $address, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function walletOrder(User $buyer, User $seller, string $paymentStatus): int
    {
        $combined = DB::table('combined_orders')->insertGetId(['user_id' => $buyer->id, 'shipping_address' => '{}', 'grand_total' => 100,
            'created_at' => now(), 'updated_at' => now()]);

        return DB::table('orders')->insertGetId(['combined_order_id' => $combined, 'user_id' => $buyer->id, 'seller_id' => $seller->id,
            'shipping_address' => '{"phone":"1"}', 'payment_type' => 'wallet', 'payment_status' => $paymentStatus, 'grand_total' => 100,
            'code' => 'AUDIT-' . uniqid(), 'date' => time(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function api(string $url, array $data)
    {
        return $this->withHeaders(self::API)->postJson('/api/v2/' . $url, $data);
    }

    // ------------------------------------------------------------------ KG-01 wallet

    public function test_the_api_order_endpoints_refuse_a_wallet_order_that_nobody_paid(): void
    {
        [$seller] = $this->seller();
        [$product, $stock] = $this->stocked($seller);
        $buyer = $this->user();
        $this->putInCart($buyer, $product);
        Sanctum::actingAs($buyer);

        foreach (['order/store', 'payments/pay/cod', 'payments/pay/manual'] as $url) {
            $this->api($url, ['payment_type' => 'wallet'])->assertOk()->assertJson(['result' => false]);
        }

        $this->assertSame(0, Order::where('user_id', $buyer->id)->count());
        $this->assertSame(1, Cart::where('user_id', $buyer->id)->count());
        $this->assertSame(5, (int) DB::table('product_stocks')->where('id', $stock)->value('qty'));
    }

    public function test_the_api_wallet_payment_still_works_with_enough_balance(): void
    {
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $buyer = $this->user(['balance' => 150]);
        $this->putInCart($buyer, $product);
        Sanctum::actingAs($buyer);

        $this->api('payments/pay/wallet', ['payment_type' => 'wallet'])->assertJson(['result' => true]);

        $this->assertSame('paid', Order::where('user_id', $buyer->id)->value('payment_status'));
        $this->assertEquals(50, $buyer->fresh()->balance);
    }

    public function test_cancelling_gives_wallet_money_back_only_when_it_was_paid(): void
    {
        $this->setting('product_manage_by_admin', 0);
        [$seller] = $this->seller();
        $ways = [
            'admin' => fn ($id) => $this->actingAs($this->admin())->post(route('orders.update_delivery_status'), ['order_id' => $id, 'status' => 'cancelled']),
            'seller' => fn ($id) => $this->actingAs($seller)->post(route('seller.orders.update_delivery_status'), ['order_id' => $id, 'status' => 'cancelled']),
            'service' => function ($id) {
                $this->actingAs($this->admin());
                (new \App\Services\OrderService)->handle_delivery_status(new \Illuminate\Http\Request(['order_id' => $id, 'status' => 'cancelled']));
            },
        ];
        foreach ($ways as $who => $cancel) {
            foreach (['paid' => 100, 'unpaid' => 0] as $status => $expected) {
                $buyer = $this->user();
                $id = $this->walletOrder($buyer, $seller, $status);
                $cancel($id);
                $this->assertSame('cancelled', Order::find($id)->delivery_status, "$who $status");
                $this->assertEquals($expected, $buyer->fresh()->balance, "$who cancels an order that is $status");
            }
        }
    }

    // ------------------------------------------------------------------ KG-03 coupons

    private function coupon(User $owner, string $type, int $product, float $discount): string
    {
        $details = $type === 'cart_base' ? ['min_buy' => 1, 'max_discount' => 1000] : [['product_id' => $product]];
        DB::table('coupons')->insert(['user_id' => $owner->id, 'type' => $type, 'code' => $code = strtoupper(uniqid('C')), 'details' => json_encode($details),
            'discount' => $discount, 'discount_type' => 'amount', 'start_date' => time() - 172800, 'end_date' => time() + 172800, 'created_at' => now(), 'updated_at' => now()]);

        return $code;
    }

    public static function couponCases(): array
    {
        $cases = [];
        foreach (['cart_base', 'product_base'] as $type) {
            foreach (['web', 'api'] as $way) {
                // discount, quantity => what is left to pay for goods of 100 each
                foreach ([[500, 1, 0], [40, 1, 60], [40, 2, $type === 'cart_base' ? 160 : 120]] as $numbers) {
                    $cases["$type by $way: $numbers[0] off $numbers[1] pieces"] = [$type, $way, ...$numbers];
                }
            }
        }

        return $cases;
    }

    /** @dataProvider couponCases */
    public function test_a_coupon_never_takes_off_more_than_the_goods_cost(string $type, string $way, int $discount, int $quantity, int $left): void
    {
        $this->setting('coupon_system', 1);
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $code = $this->coupon($seller, $type, $product, $discount);
        $buyer = $this->user();
        $row = $this->putInCart($buyer, $product, $quantity);
        if ($way === 'web') {
            $this->actingAs($buyer)->post(route('checkout.apply_coupon_code'), ['code' => $code])->assertOk();
        } else {
            Sanctum::actingAs($buyer);
            $this->api('coupon-apply', ['coupon_code' => $code])->assertJson(['result' => true]);
        }
        $this->assertEquals($quantity * 100 - $left, Cart::find($row)->discount, 'the discount shown in the cart');

        if ($way === 'web') {
            $this->post(route('payment.checkout'), ['payment_option' => 'cash_on_delivery']);
        } else {
            $this->api('payments/pay/cod', ['payment_type' => 'cash_on_delivery'])->assertJson(['result' => true]);
        }
        $order = Order::where('user_id', $buyer->id)->firstOrFail();
        $this->assertEquals($left, $order->grand_total);
    }

    // ------------------------------------------------------------------ KG-04 quantities

    public function test_the_app_cart_refuses_quantities_that_cannot_be_bought(): void
    {
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $buyer = $this->user();
        $row = $this->putInCart($buyer, $product, 2);
        Sanctum::actingAs($buyer);
        DB::table('products')->where('id', $product)->update(['min_qty' => -5]);

        foreach ([-3, 0, 1.5, 'abc', null] as $quantity) {
            $this->api('carts/change-quantity', ['id' => $row, 'quantity' => $quantity])->assertJson(['result' => false]);
            $this->assertSame(2, (int) Cart::find($row)->quantity, json_encode($quantity));
        }
        foreach ([-3, 0, 'abc'] as $quantity) {
            $this->api('carts/process', ['cart_ids' => (string) $row, 'cart_quantities' => (string) $quantity])->assertJson(['result' => false]);
            $this->assertSame(2, (int) Cart::find($row)->quantity, json_encode($quantity));
        }
        $this->api('carts/add', ['id' => $product, 'variant' => '', 'quantity' => -1])->assertJson(['result' => false]);
        $this->assertSame(2, (int) Cart::find($row)->quantity);

        DB::table('products')->where('id', $product)->update(['min_qty' => 2]);
        $this->api('carts/change-quantity', ['id' => $row, 'quantity' => 1])->assertJson(['result' => false]);
        $this->api('carts/change-quantity', ['id' => $row, 'quantity' => 3])->assertJson(['result' => true]);
        $this->assertSame(3, (int) Cart::find($row)->quantity);
        $this->api('carts/process', ['cart_ids' => (string) $row, 'cart_quantities' => '4'])->assertJson(['result' => true]);
        $this->assertSame(4, (int) Cart::find($row)->quantity);
    }

    public function test_the_website_cart_refuses_a_quantity_below_one(): void
    {
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        DB::table('products')->where('id', $product)->update(['min_qty' => -5]);
        $buyer = $this->user();
        $this->actingAs($buyer)->post(route('cart.addToCart'), ['id' => $product, 'quantity' => -2])->assertOk()->assertJson(['status' => 0]);
        $this->assertSame(0, Cart::where('user_id', $buyer->id)->count());

        $row = $this->putInCart($buyer, $product, 2);
        $this->post(route('cart.updateQuantity'), ['id' => $row, 'quantity' => -2])->assertOk();
        $this->assertSame(2, (int) Cart::find($row)->quantity);
        $this->post(route('cart.updateQuantity'), ['id' => $row, 'quantity' => 3])->assertOk();
        $this->assertSame(3, (int) Cart::find($row)->quantity);
    }

    public static function badCartRows(): array
    {
        return ['quantity, web' => [['quantity' => -1], 'web'], 'quantity, api' => [['quantity' => -1], 'api'],
            'shipping, web' => [['shipping_cost' => -500], 'web'], 'shipping, api' => [['shipping_cost' => -500], 'api']];
    }

    /** @dataProvider badCartRows */
    public function test_bad_rows_already_in_a_cart_never_become_an_order(array $bad, string $way): void
    {
        [$seller] = $this->seller();
        [$digital] = $this->stocked($seller);
        [$normal] = $this->stocked($seller);
        DB::table('products')->where('id', $digital)->update(['digital' => 1]);
        $buyer = $this->user();
        $this->putInCart($buyer, $normal, 5);
        $this->putInCart($buyer, $digital, 1, $bad);
        if ($way === 'web') {
            $this->actingAs($buyer)->post(route('payment.checkout'), ['payment_option' => 'cash_on_delivery'])->assertRedirect();
        } else {
            Sanctum::actingAs($buyer);
            $this->api('payments/pay/cod', ['payment_type' => 'cash_on_delivery'])->assertJson(['result' => false]);
        }
        $this->assertSame(0, Order::where('user_id', $buyer->id)->count());
        $this->assertSame(5, (int) DB::table('product_stocks')->where('product_id', $normal)->value('qty'), 'stock must be given back');
    }

    /** Products saved before the forms were corrected, or changed in a way the form cannot see. */
    public function test_a_product_whose_price_is_below_zero_cannot_be_ordered(): void
    {
        [$seller] = $this->seller();
        foreach (['web', 'api'] as $way) {
            [$product] = $this->stocked($seller);
            DB::table('products')->where('id', $product)->update(['discount' => 150, 'discount_type' => 'amount']);
            $buyer = $this->user();
            $this->putInCart($buyer, $product);
            if ($way === 'web') {
                $this->actingAs($buyer)->post(route('payment.checkout'), ['payment_option' => 'cash_on_delivery'])->assertRedirect();
            } else {
                Sanctum::actingAs($buyer);
                $this->api('payments/pay/cod', ['payment_type' => 'cash_on_delivery'])->assertJson(['result' => false]);
            }
            $this->assertSame(0, Order::where('user_id', $buyer->id)->count(), $way);
        }
    }

    // ------------------------------------------------------------------ KG-05 product forms

    public static function badProductValues(): array
    {
        return [
            'minimum quantity' => [['min_qty' => -5], 'min_qty'],
            'zero minimum' => [['min_qty' => 0], 'min_qty'],
            'discount' => [['discount' => -50], 'discount'],
            'stock' => [['current_stock' => -3], 'current_stock'],
            'shipping' => [['shipping_type' => 'flat_rate', 'flat_shipping_cost' => -500], 'flat_shipping_cost'],
            'shipping, sent directly' => [['shipping_cost' => -500], 'shipping_cost'],
            'tax' => [['tax_id' => [1], 'tax' => [-20], 'tax_type' => ['amount']], 'tax.0'],
            'variant price' => [['price_Red' => -10], 'price_Red'],
            'variant stock' => [['qty_Red' => -1], 'qty_Red'],
            'discount above a variant price' => [['discount' => 50, 'price_Red' => 20], 'price_Red'],
        ];
    }

    private function productForm(array $with = []): array
    {
        $category = DB::table('categories')->where('digital', 0)->value('id');

        return $with + ['name' => 'Audit form product', 'unit' => 'pc', 'min_qty' => 1, 'unit_price' => 100, 'category_ids' => [$category],
            'category_id' => $category, 'tags' => [null], 'current_stock' => 3, 'discount' => 0, 'discount_type' => 'amount', 'date_range' => null,
            'shipping_type' => 'free', 'lang' => 'en', 'button' => 'publish', 'description' => null, 'photos' => null, 'weight' => 0,
            'low_stock_quantity' => 1];
    }

    /** @dataProvider badProductValues */
    public function test_a_product_cannot_be_saved_with_values_below_zero(array $bad, string $field): void
    {
        [$seller] = $this->seller();

        $this->actingAs($seller)->post(route('seller.products.store'), $this->productForm($bad))->assertSessionHasErrors($field);
        $this->assertSame(0, Product::where('user_id', $seller->id)->count());
    }

    public function test_a_normal_seller_product_is_still_saved(): void
    {
        [$seller] = $this->seller();

        $this->actingAs($seller)->post(route('seller.products.store'), $this->productForm(['discount' => 10, 'shipping_type' => 'flat_rate', 'flat_shipping_cost' => 5]))
            ->assertSessionHasNoErrors();
        $product = Product::where('user_id', $seller->id)->firstOrFail();
        $this->assertEquals([10, 5], [$product->discount, $product->shipping_cost]);
    }

    public function test_the_wholesale_form_refuses_values_below_zero(): void
    {
        $this->actingAs($this->admin());
        $request = \App\Http\Requests\WholesaleProductRequest::create('/', 'POST', ['name' => 'x', 'min_qty' => -5, 'unit_price' => 100, 'current_stock' => -1,
            'flat_shipping_cost' => -5, 'wholesale_min_qty' => [-1], 'wholesale_max_qty' => [5], 'wholesale_price' => [-3], 'category_ids' => [1], 'category_id' => 1, 'unit' => 'pc']);
        $errors = validator($request->all(), $request->rules())->errors();

        foreach (['min_qty', 'current_stock', 'flat_shipping_cost', 'wholesale_min_qty.0', 'wholesale_price.0'] as $field) {
            $this->assertTrue($errors->has($field), $field);
        }
        $this->assertFalse($errors->has('wholesale_max_qty.0'));
    }

    public function test_the_bulk_import_refuses_prices_and_stock_below_zero(): void
    {
        $rules = (new \App\Models\ProductsImport)->rules();
        $fails = function (string $field, $value) use ($rules) {
            $failed = false;
            $rules[$field]($field, $value, function () use (&$failed) {
                $failed = true;
            });

            return $failed;
        };
        $this->assertTrue($fails('unit_price', -5));
        $this->assertTrue($fails('unit_price', 'abc'));
        $this->assertTrue($fails('current_stock', -1));
        $this->assertFalse($fails('unit_price', 5));
        $this->assertFalse($fails('current_stock', 0));
    }

    // ------------------------------------------------------------------ KG-06 descriptions

    private const BAD_HTML = '<p style="color:#ff0000" onclick="qaxss()">Nice <b>bag</b></p><img src="https://example.com/a.jpg" onerror="qaxss()">'
        . '<script>qaxss()</script><a href="javascript:qaxss()">x</a><svg onload="qaxss()"></svg><iframe src="https://evil.test/qaxss"></iframe>'
        . '<iframe width="560" height="315" src="https://www.youtube.com/embed/abc"></iframe><table><tr><td>Cotton</td></tr></table>';

    public function test_a_product_description_cannot_run_a_script(): void
    {
        [$seller] = $this->seller();
        [$id] = $this->stocked($seller);
        DB::table('products')->where('id', $id)->update(['description' => self::BAD_HTML, 'published' => 1, 'approved' => 1]);
        $product = Product::findOrFail($id);

        $page = $this->get(route('product', $product->slug))->assertOk()->getContent();
        $app = $this->withHeaders(self::API)->getJson('/api/v2/products/' . $product->slug)->assertOk()->json('data.0.description');
        $clean = $product->getTranslation('description');
        foreach (['page' => $page, 'app' => $app, 'editor' => $clean] as $where => $html) {
            $this->assertStringNotContainsString('qaxss', $html, $where);
            foreach (['<b>bag</b>', 'https://example.com/a.jpg', 'youtube.com/embed/abc', 'color:#ff0000', '<td>Cotton</td>'] as $kept) {
                $this->assertStringContainsString($kept, $html, $where);
            }
        }

        DB::table('product_translations')->insert(['product_id' => $id, 'name' => 'x', 'unit' => 'pc', 'lang' => 'en', 'description' => self::BAD_HTML,
            'created_at' => now(), 'updated_at' => now()]);
        $this->assertStringNotContainsString('qaxss', Product::find($id)->getTranslation('description', 'en'));
        $this->assertSame('x', Product::find($id)->getTranslation('name', 'en'));
    }

    public function test_a_classified_description_cannot_run_a_script(): void
    {
        $product = new \App\Models\CustomerProduct;
        $product->setRelation('customer_product_translations', collect());
        $product->description = self::BAD_HTML;
        $this->assertStringContainsString('<b>bag</b>', $product->getTranslation('description'));
        $this->assertStringNotContainsString('qaxss', $product->getTranslation('description'));
    }
}
