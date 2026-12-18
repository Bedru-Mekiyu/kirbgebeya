<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Shop;
use App\Models\User;
use App\Notifications\OrderNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\MakesSellers;
use Tests\TestCase;

/** KG-09 to KG-14 of the audit of 2026-12-17: who may buy what, where it goes, and money that has to go back. */
class OrderRulesTest extends TestCase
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
        Http::fake(['*' => Http::response(['status' => 'failed'], 400)]);
        DB::table('addons')->where('unique_identifier', 'seller_subscription')->update(['activated' => 0]);
        foreach (['minimum_order_amount_check' => 0, 'vendor_system_activation' => 1, 'shipping_type' => 'product_wise_shipping',
            'pickup_point' => 0, 'product_manage_by_admin' => 0, 'vendor_commission_activation' => 0] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        $this->forgetSettings();
    }

    private function forgetSettings(): void
    {
        Cache::flush();
        app()->forgetInstance('kirb_settings_map');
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
        return User::where('user_type', 'admin')->orderBy('id')->firstOrFail();
    }

    private function address(User $user, array $with = []): int
    {
        return DB::table('addresses')->insertGetId($with + ['user_id' => $user->id, 'address' => 'Audit street', 'country_id' => 1, 'state_id' => 1,
            'city_id' => 1, 'phone' => '1', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function putInCart(User $user, int $product, array $with = []): int
    {
        $with += ['address_id' => 0, 'shipping_type' => 'home_delivery'];

        return DB::table('carts')->insertGetId($with + ['user_id' => $user->id, 'owner_id' => Product::find($product)->user_id,
            'product_id' => $product, 'variation' => '', 'price' => 100, 'tax' => 0, 'shipping_cost' => 0, 'discount' => 0,
            'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function change(int $product, array $values): void
    {
        DB::table('products')->where('id', $product)->update($values);
    }

    /** Places the order and returns it, or null when it was refused. */
    private function order(User $buyer, string $way, string $payment = 'cash_on_delivery'): ?Order
    {
        if ($way === 'web') {
            $this->actingAs($buyer)->post(route('payment.checkout'), ['payment_option' => $payment])->assertRedirect();
        } else {
            Sanctum::actingAs($buyer);
            $this->withHeaders(self::API)->postJson('/api/v2/order/store', ['payment_type' => $payment])->assertOk();
        }

        return Order::where('user_id', $buyer->id)->latest('id')->first();
    }

    public static function ways(): array
    {
        return ['web' => ['web'], 'api' => ['api']];
    }

    private function logIn(User $user, string $url = '/login')
    {
        return $this->post($url, ['email' => $user->email, 'password' => 'Secret12345!']);
    }

    // ------------------------------------------------------------------ KG-12 registering with a cart

    public function test_registering_keeps_the_cart_and_logs_the_customer_in(): void
    {
        $this->setting('google_recaptcha', 0);
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $row = DB::table('carts')->insertGetId(['temp_user_id' => 'audit-guest', 'owner_id' => $seller->id, 'product_id' => $product, 'variation' => '',
            'price' => 100, 'tax' => 0, 'shipping_cost' => 0, 'discount' => 0, 'quantity' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $email = 'audit-' . uniqid() . '@localhost.test';

        $this->withSession(['temp_user_id' => 'audit-guest'])->post('/register', ['name' => 'New buyer', 'email' => $email,
            'password' => 'Secret12345!', 'password_confirmation' => 'Secret12345!'])->assertRedirect();

        $user = User::where('email', $email)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $cart = Cart::find($row);
        $this->assertNotNull($cart, 'the cart was thrown away');
        $this->assertSame([$user->id, null, 2], [(int) $cart->user_id, $cart->temp_user_id, (int) $cart->quantity]);
        $this->assertNull(session('temp_user_id'));
    }

    // ------------------------------------------------------------------ KG-14 and KG-13 what can be bought

    public static function unavailableProducts(): array
    {
        $cases = [];
        foreach (['not approved', 'not published', 'seller not verified', 'seller suspended', 'sellers switched off'] as $case) {
            $cases["$case, web"] = [$case, 'web'];
            $cases["$case, api"] = [$case, 'api'];
        }

        return $cases;
    }

    /** @dataProvider unavailableProducts */
    public function test_a_product_that_is_not_for_sale_cannot_be_added_or_ordered(string $case, string $way): void
    {
        [$seller, $shop] = $this->seller();
        [$product, $stock] = $this->stocked($seller);
        $buyer = $this->user();
        $row = $this->putInCart($buyer, $product, ['address_id' => $this->address($buyer)]);
        match ($case) {
            'not approved' => $this->change($product, ['approved' => 0]),
            'not published' => $this->change($product, ['published' => 0]),
            'seller not verified' => DB::table('shops')->where('id', $shop)->update(['verification_status' => 0]),
            'seller suspended' => DB::table('users')->where('id', $seller->id)->update(['banned' => 1]),
            'sellers switched off' => $this->setting('vendor_system_activation', 0),
        };

        $this->assertNull($this->order($buyer, $way), 'it was ordered');
        $this->assertNotNull(Cart::find($row));
        $this->assertSame(5, (int) DB::table('product_stocks')->where('id', $stock)->value('qty'));

        Cart::where('id', $row)->delete();
        if ($way === 'web') {
            $this->post('/cart/addtocart', ['id' => $product, 'quantity' => 1])->assertJson(['status' => 0]);
        } else {
            $this->withHeaders(self::API)->postJson('/api/v2/carts/add', ['id' => $product, 'variant' => '', 'quantity' => 1])->assertJson(['result' => false]);
        }
        $this->assertSame(0, Cart::where('user_id', $buyer->id)->count(), 'it was added to the cart');
    }

    /** @dataProvider ways */
    public function test_a_product_that_is_for_sale_can_be_added_and_ordered(string $way): void
    {
        [$seller] = $this->seller();
        [$product, $stock] = $this->stocked($seller);
        $buyer = $this->user();
        if ($way === 'web') {
            $this->actingAs($buyer)->post('/cart/addtocart', ['id' => $product, 'quantity' => 1])->assertJson(['status' => 1]);
        } else {
            Sanctum::actingAs($buyer);
            $this->withHeaders(self::API)->postJson('/api/v2/carts/add', ['id' => $product, 'variant' => '', 'quantity' => 1])->assertOk();
        }
        $this->assertSame(1, Cart::where('user_id', $buyer->id)->count());
        Cart::where('user_id', $buyer->id)->update(['address_id' => $this->address($buyer), 'shipping_type' => 'home_delivery']);

        $this->assertNotNull($this->order($buyer, $way));
        $this->assertSame(4, (int) DB::table('product_stocks')->where('id', $stock)->value('qty'));
    }

    public function test_an_in_house_product_does_not_need_a_seller(): void
    {
        $this->setting('vendor_system_activation', 0);
        [$product] = $this->stocked($this->admin());
        $this->change($product, ['added_by' => 'admin']);
        $buyer = $this->user();
        $this->putInCart($buyer, $product, ['address_id' => $this->address($buyer)]);

        $this->assertNotNull($this->order($buyer, 'web'));
    }

    public function test_the_api_hides_products_that_are_not_for_sale(): void
    {
        [$seller, $shop] = $this->seller();
        $product = $this->stocked($seller)[0];
        $slug = Product::find($product)->slug;
        $get = fn ($url) => $this->withHeaders(self::API)->getJson('/api/v2/' . $url);
        $lists = fn ($url) => collect($get($url)->assertOk()->json('data'))->contains('id', $product);

        $get('products/' . $slug)->assertOk();
        $this->assertTrue($lists('products'));
        $this->assertTrue($lists('products/seller/' . $shop));

        $this->change($product, ['approved' => 0]);
        $get('products/' . $slug)->assertNotFound();
        $get('products/' . $product)->assertNotFound();
        $this->assertFalse($lists('products'));
        $this->assertFalse($lists('products/seller/' . $shop));

        $this->change($product, ['approved' => 1]);
        DB::table('users')->where('id', $seller->id)->update(['banned' => 1]);
        $get('products/' . $slug)->assertNotFound();
    }

    public function test_the_products_of_a_suspended_seller_leave_the_search(): void
    {
        [$seller, $shop] = $this->seller();
        $product = $this->stocked($seller)[0];
        $listed = fn () => filter_products(Product::query()->where('id', $product))->exists();
        $this->assertTrue($listed());

        $this->actingAs($this->admin())->post(route('sellers.ban', $shop))->assertRedirect();
        $this->assertSame(1, (int) $seller->fresh()->banned);
        $this->assertFalse($listed(), 'after the ban');

        // approving the shop again must not put a suspended seller back on sale
        DB::table('shops')->where('id', $shop)->update(['verification_status' => 1]);
        Cache::forget('verified_sellers_id');
        $this->assertFalse($listed(), 'after the shop was verified again');
    }

    // ------------------------------------------------------------------ KG-13 suspended customers

    public function test_a_suspended_customer_cannot_stay_logged_in_by_any_web_login(): void
    {
        foreach (['/login', '/users/login/cart'] as $url) {
            $customer = $this->user(['banned' => 1]);
            $this->logIn($customer, $url);
            $this->get(route('cart'));
            $this->assertGuest('web');
        }

        $customer = $this->user();
        $this->logIn($customer);
        $this->get(route('cart'));
        $this->assertAuthenticatedAs($customer);
    }

    /** @dataProvider ways */
    public function test_a_suspended_customer_cannot_order(string $way): void
    {
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $buyer = $this->user();
        $this->putInCart($buyer, $product, ['address_id' => $this->address($buyer)]);
        $buyer->forceFill(['banned' => 1])->save();

        $this->assertNull($this->order($buyer->fresh(), $way));
    }

    // ------------------------------------------------------------------ KG-10 address and shipping

    /** @dataProvider ways */
    public function test_an_order_needs_an_address_of_the_buyer(string $way): void
    {
        [$seller] = $this->seller();
        [$product, $stock] = $this->stocked($seller);
        foreach (['none' => 0, 'of somebody else' => $this->address($this->user()), 'deleted' => 99999999] as $which => $address) {
            $buyer = $this->user();
            $this->putInCart($buyer, $product, ['address_id' => $address]);
            $this->assertNull($this->order($buyer, $way), "address: $which");
            $this->assertSame(1, Cart::where('user_id', $buyer->id)->count());
        }
        $this->assertSame(5, (int) DB::table('product_stocks')->where('id', $stock)->value('qty'));
        $this->assertSame(0, DB::table('combined_orders')->where('user_id', $buyer->id)->count());
    }

    /** @dataProvider ways */
    public function test_shipping_is_worked_out_again_when_the_order_is_placed(string $way): void
    {
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $this->change($product, ['shipping_type' => 'flat_rate', 'shipping_cost' => 150]);
        // the step that chooses the delivery was skipped, or it was told something that is not on offer
        $rows = ['skipped' => ['shipping_type' => ''], 'made cheaper' => ['shipping_cost' => 1], 'below zero' => ['shipping_cost' => -500],
            'old price' => ['shipping_cost' => 400], 'carrier that is not used' => ['shipping_type' => 'carrier', 'carrier_id' => 999]];
        foreach ($rows as $case => $row) {
            $buyer = $this->user();
            $this->putInCart($buyer, $product, $row + ['address_id' => $this->address($buyer)]);
            $order = $this->order($buyer, $way);
            $this->assertNotNull($order, $case);
            $this->assertEquals(250, $order->grand_total, $case);
            $this->assertSame('home_delivery', $order->shipping_type, $case);
            $this->assertEquals(150, $order->orderDetails->first()->shipping_cost, $case);
            $this->assertEquals(250, DB::table('combined_orders')->where('id', $order->combined_order_id)->value('grand_total'), $case);
        }
    }

    /** @dataProvider ways */
    public function test_free_pickup_is_only_for_a_pickup_point_that_is_open(string $way): void
    {
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $this->change($product, ['shipping_type' => 'flat_rate', 'shipping_cost' => 150]);
        $point = fn (int $open) => DB::table('pickup_points')->insertGetId(['staff_id' => 0, 'name' => 'Audit point', 'address' => 'x', 'phone' => '1',
            'pick_up_status' => $open, 'created_at' => now(), 'updated_at' => now()]);
        [$open, $closed] = [$point(1), $point(0)];
        $try = function (int $id) use ($product, $way) {
            $buyer = $this->user();
            $this->putInCart($buyer, $product, ['shipping_type' => 'pickup_point', 'pickup_point' => $id, 'address_id' => $this->address($buyer)]);

            return $this->order($buyer, $way);
        };

        $this->assertNull($try($open), 'pickup is switched off');
        $this->setting('pickup_point', 1);
        $this->assertNull($try($closed), 'closed point');
        $this->assertNull($try(99999999), 'unknown point');
        $order = $try($open);
        $this->assertNotNull($order);
        $this->assertEquals([100, $open], [$order->grand_total, $order->pickup_point_id]);
    }

    /** @dataProvider ways */
    public function test_with_carriers_the_buyer_must_choose_one_that_serves_the_address(string $way): void
    {
        $this->setting('shipping_type', 'carrier_wise_shipping');
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $zone = DB::table('zones')->insertGetId(['name' => 'Audit zone', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $country = DB::table('countries')->insertGetId(['code' => 'ZZ', 'name' => 'Audit land', 'zone_id' => $zone, 'status' => 1]);
        $carrier = function (int $zone, int $status) {
            $id = DB::table('carriers')->insertGetId(['name' => 'Audit carrier', 'transit_time' => 1, 'free_shipping' => 0, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
            $range = DB::table('carrier_ranges')->insertGetId(['carrier_id' => $id, 'billing_type' => 'price_based', 'delimiter1' => 0, 'delimiter2' => 1000, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('carrier_range_prices')->insert(['carrier_id' => $id, 'carrier_range_id' => $range, 'zone_id' => $zone, 'price' => 70, 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        };
        $try = function ($id, string $type = 'carrier') use ($product, $way, $country) {
            $buyer = $this->user();
            $this->putInCart($buyer, $product, ['shipping_type' => $type, 'carrier_id' => $id, 'address_id' => $this->address($buyer, ['country_id' => $country])]);

            return $this->order($buyer, $way);
        };
        $this->assertNotNull($try(null), 'no carrier serves this address, as before');

        app()->forgetInstance('kirb_active_carriers_zone_' . $zone);
        $good = $carrier($zone, 1);
        $refused = ['none' => null, 'another zone' => $carrier($zone + 1000, 1), 'switched off' => $carrier($zone, 0)];
        foreach ($refused as $case => $id) {
            $this->assertNull($try($id), $case);
        }
        $this->assertNull($try(null, 'home_delivery'), 'home delivery instead of a carrier');
        $order = $try($good);
        $this->assertNotNull($order);
        $this->assertEquals([170, $good, 'carrier'], [$order->grand_total, $order->carrier_id, $order->shipping_type]);
    }

    /** @dataProvider ways */
    public function test_a_digital_product_needs_no_address_and_its_order_can_be_opened(string $way): void
    {
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $this->change($product, ['digital' => 1, 'shipping_cost' => 150]);
        $buyer = $this->user();
        $this->putInCart($buyer, $product, ['shipping_type' => '']);

        $order = $this->order($buyer, $way);

        $this->assertNotNull($order);
        $this->assertEquals(100, $order->grand_total);
        $this->actingAs($buyer)->get(route('purchase_history.details', encrypt($order->id)))->assertOk();
        $this->actingAs($seller)->get(route('seller.orders.show', encrypt($order->id)))->assertOk();
    }

    public function test_a_guest_order_uses_the_guests_address_and_the_real_shipping(): void
    {
        $this->setting('guest_checkout_activation', 1);
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $this->change($product, ['shipping_type' => 'flat_rate', 'shipping_cost' => 150]);
        DB::table('carts')->insert(['temp_user_id' => 'audit-guest', 'owner_id' => $seller->id, 'product_id' => $product, 'variation' => '',
            'price' => 100, 'tax' => 0, 'shipping_cost' => 0, 'discount' => 0, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $email = 'audit-' . uniqid() . '@localhost.test';
        $guest = ['name' => 'Guest buyer', 'email' => $email, 'address' => 'Guest street', 'country_id' => 1, 'state_id' => 1, 'city_id' => 1,
            'postal_code' => '1000', 'phone' => '+251911000000', 'longitude' => null, 'latitude' => null];

        $this->withSession(['temp_user_id' => 'audit-guest', 'guest_shipping_info' => $guest])
            ->post(route('payment.checkout'), ['payment_option' => 'cash_on_delivery'])->assertRedirect(route('order_confirmed'));

        $order = Order::where('user_id', User::where('email', $email)->value('id'))->firstOrFail();
        $this->assertEquals(250, $order->grand_total);
        $address = json_decode($order->shipping_address, true);
        $this->assertSame(['Guest buyer', 'Guest street', '+251911000000'], [$address['name'], $address['address'], $address['phone']]);
    }

    public function test_a_wallet_that_cannot_pay_the_shipping_leaves_no_order_behind(): void
    {
        $this->setting('wallet_system', 1);
        [$seller] = $this->seller();
        [$product, $stock] = $this->stocked($seller);
        $this->change($product, ['shipping_type' => 'flat_rate', 'shipping_cost' => 150]);
        $buyer = $this->user(['balance' => 120]);
        $this->putInCart($buyer, $product, ['address_id' => $this->address($buyer)]);

        $this->assertNull($this->order($buyer, 'web', 'wallet'));
        $this->assertEquals(120, $buyer->fresh()->balance);
        $this->assertSame(5, (int) DB::table('product_stocks')->where('id', $stock)->value('qty'));

        $buyer->forceFill(['balance' => 300])->save();
        $this->assertSame('paid', $this->order($buyer->fresh(), 'web', 'wallet')->payment_status);
        $this->assertEquals(50, $buyer->fresh()->balance);
    }

    // ------------------------------------------------------------------ KG-11 cancelled and paid

    /** @return array{0: Order, 1: User, 2: string} an unpaid Chapa order of 100, its buyer and its payment reference */
    private function chapaOrder(User $seller, int $product): array
    {
        $buyer = $this->user();
        $this->putInCart($buyer, $product, ['address_id' => $this->address($buyer)]);
        $order = $this->order($buyer, 'web', 'chapa');
        $ref = 'kirbgebeya-' . $order->combined_order_id . '-' . \Illuminate\Support\Str::uuid();
        $order->forceFill(['tx_ref' => $ref, 'payment_details' => json_encode(['tx_ref' => $ref, 'tx_refs' => [$ref]])])->save();

        return [$order->fresh(), $buyer, $ref];
    }

    private function chapaConfirms(string $ref): string
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response(['status' => 'success', 'data' => ['status' => 'success', 'tx_ref' => $ref, 'currency' => 'ETB', 'amount' => 100]], 200)]);

        return (string) $this->post('/chapa/callback', ['trx_ref' => $ref])->getContent();
    }

    private function owed(int $shop): float
    {
        return (float) Shop::find($shop)->admin_to_pay;
    }

    private function refundAlerts(Order $order): int
    {
        return Notification::sent($this->admin(), OrderNotification::class, function ($notification) use ($order) {
            $data = $notification->toArray(null);

            return $data['order_id'] === $order->id && str_contains($data['status'], 'refund');
        })->count();
    }

    public function test_a_payment_that_arrives_after_the_cancellation_is_flagged_and_not_given_to_the_seller(): void
    {
        $cancel = [
            'customer' => fn ($order, $buyer) => $this->actingAs($buyer)->post(route('purchase_history.destroy', $order->id)),
            'clean-up' => function ($order) {
                DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subHours(50)]);
                $this->artisan('kirb:cancel-stale-orders');
            },
        ];
        foreach ($cancel as $who => $way) {
            [$seller, $shop] = $this->seller();
            [$product, $stock] = $this->stocked($seller);
            [$order, $buyer, $ref] = $this->chapaOrder($seller, $product);
            $way($order, $buyer);
            $this->assertSame('cancelled', $order->fresh()->delivery_status, $who);
            $this->assertFalse($order->fresh()->needsRefund(), $who);

            $this->assertStringContainsString('paid', $this->chapaConfirms($ref));
            $order->refresh();
            $this->assertSame(['cancelled', 'paid', 0.0], [$order->delivery_status, $order->payment_status, $this->owed($shop)], $who);
            $this->assertTrue($order->needsRefund(), $who);
            $this->assertSame(1, $this->refundAlerts($order), $who);

            $this->assertStringContainsString('already_paid', $this->chapaConfirms($ref));
            $this->assertSame([1, 0.0], [$this->refundAlerts($order), $this->owed($shop)], "$who, sent twice");
            $this->assertSame(5, (int) DB::table('product_stocks')->where('id', $stock)->value('qty'), $who);
        }
    }

    public function test_the_app_payment_helper_follows_the_same_rules(): void
    {
        [$seller, $shop] = $this->seller();
        [$product] = $this->stocked($seller);
        [$cancelled] = $this->chapaOrder($seller, $product);
        $cancelled->forceFill(['delivery_status' => 'cancelled'])->save();
        checkout_done($cancelled->combined_order_id, '{}');
        $this->assertSame([0.0, 1], [$this->owed($shop), $this->refundAlerts($cancelled)]);

        [$order] = $this->chapaOrder($seller, $product);
        checkout_done($order->combined_order_id, '{"first":1}');
        checkout_done($order->combined_order_id, '{"second":1}');
        $this->assertSame(100.0, $this->owed($shop), 'credited once');
        $this->assertSame(['paid', '{"first":1}'], [$order->fresh()->payment_status, $order->fresh()->payment_details]);
    }

    public function test_cancelling_a_paid_order_asks_for_a_refund(): void
    {
        $ways = [
            'admin' => fn ($id) => $this->actingAs($this->admin())->post(route('orders.update_delivery_status'), ['order_id' => $id, 'status' => 'cancelled']),
            'seller' => fn ($id, $seller) => $this->actingAs($seller)->post(route('seller.orders.update_delivery_status'), ['order_id' => $id, 'status' => 'cancelled']),
            'service' => function ($id) {
                $this->actingAs($this->admin());
                (new \App\Services\OrderService)->handle_delivery_status(new \Illuminate\Http\Request(['order_id' => $id, 'status' => 'cancelled']));
            },
        ];
        foreach ($ways as $who => $cancel) {
            [$seller, $shop] = $this->seller();
            [$product] = $this->stocked($seller);
            [$order, $buyer, $ref] = $this->chapaOrder($seller, $product);
            $this->chapaConfirms($ref);
            $this->assertSame(100.0, $this->owed($shop));

            $cancel($order->id, $seller);

            $order->refresh();
            $this->assertTrue($order->needsRefund(), $who);
            $this->assertSame([1, 0.0, 0.0], [$this->refundAlerts($order), $this->owed($shop), (float) $buyer->fresh()->balance], $who);
        }
    }

    public function test_marking_a_cancelled_order_paid_does_not_credit_the_seller(): void
    {
        [$seller, $shop] = $this->seller();
        [$product] = $this->stocked($seller);
        [$order] = $this->chapaOrder($seller, $product);
        $order->forceFill(['delivery_status' => 'cancelled'])->save();

        $this->actingAs($this->admin())->post(route('orders.update_payment_status'), ['order_id' => $order->id, 'status' => 'paid']);

        $this->assertSame(0.0, $this->owed($shop));
        $this->assertTrue($order->fresh()->needsRefund());
    }

    public function test_an_admin_sees_the_orders_to_refund_and_marks_them_done_once(): void
    {
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        [$order, $buyer] = $this->chapaOrder($seller, $product);
        [$other] = $this->chapaOrder($seller, $product);
        $this->actingAs($this->admin());
        $this->post(route('orders.mark_refunded'), ['order_id' => $order->id]);
        $this->assertNull($order->fresh()->refunded_at, 'nothing to refund yet');

        $order->forceFill(['delivery_status' => 'cancelled', 'payment_status' => 'paid'])->save();
        $this->assertSame([$order->id], Order::awaitingRefund()->whereIn('id', [$order->id, $other->id])->pluck('id')->all());
        $this->get(route('all_orders.index', ['payment_status' => 'refund_needed']))->assertOk()->assertSee($order->code)->assertDontSee($other->code);
        $this->get(route('all_orders.show', encrypt($order->id)))->assertOk()->assertSee(route('orders.mark_refunded'));

        $this->actingAs($buyer)->post(route('orders.mark_refunded'), ['order_id' => $order->id]);
        $this->assertNull($order->fresh()->refunded_at, 'a customer marked it');

        $this->actingAs($this->admin())->post(route('orders.mark_refunded'), ['order_id' => $order->id])->assertRedirect();
        $this->assertNotNull($order->fresh()->refunded_at);
        $this->assertFalse($order->fresh()->needsRefund());
        $this->get(route('all_orders.index', ['payment_status' => 'refund_needed']))->assertOk()->assertDontSee($order->code);
    }

    /** @dataProvider ways */
    public function test_a_customer_can_cancel_only_a_pending_unpaid_order(string $way): void
    {
        [$seller] = $this->seller();
        [$product, $stock] = $this->stocked($seller);
        [$order, $buyer] = $this->chapaOrder($seller, $product);
        $cancel = function () use ($way, $order, $buyer) {
            if ($way === 'web') {
                $this->actingAs($buyer)->post(route('purchase_history.destroy', $order->id));
            } else {
                Sanctum::actingAs($buyer);
                (new \App\Http\Controllers\Api\V2\OrderController)->order_cancel($order->id);
            }

            return $order->fresh()->delivery_status;
        };

        $order->forceFill(['payment_status' => 'paid'])->save();
        $this->assertSame('pending', $cancel());
        $order->forceFill(['payment_status' => 'unpaid'])->save();
        $this->assertSame('cancelled', $cancel());
        $cancel();
        $this->assertSame(5, (int) DB::table('product_stocks')->where('id', $stock)->value('qty'));
        $this->assertSame('cancelled', $order->orderDetails()->value('delivery_status'));
    }

    // ------------------------------------------------------------------ KG-09 refunds

    /** @return array{0: Order, 1: User} an order of two products of 100, of which only the first has 40 off, paid and delivered */
    private function discountedOrder(User $seller): array
    {
        $this->setting('coupon_system', 1);
        $this->setting('refund_request_time', 30);
        [$first, $second] = [$this->stocked($seller)[0], $this->stocked($seller)[0]];
        if (addon_is_activated('refund_request')) {
            DB::table('products')->whereIn('id', [$first, $second])->update(['refundable' => 1]);
        }
        DB::table('coupons')->insert(['user_id' => $seller->id, 'type' => 'product_base', 'code' => $code = strtoupper(uniqid('C')),
            'details' => json_encode([['product_id' => $first]]), 'discount' => 40, 'discount_type' => 'amount',
            'start_date' => time() - 172800, 'end_date' => time() + 172800, 'created_at' => now(), 'updated_at' => now()]);
        $buyer = $this->user();
        $address = $this->address($buyer);
        $this->putInCart($buyer, $first, ['address_id' => $address]);
        $this->putInCart($buyer, $second, ['address_id' => $address]);
        $this->actingAs($buyer)->post(route('checkout.apply_coupon_code'), ['code' => $code])->assertOk();
        $order = $this->order($buyer, 'web', 'chapa');
        $this->assertEquals([160, 40], [$order->grand_total, $order->coupon_discount]);

        return [$order, $buyer];
    }

    public function test_the_refund_of_an_item_is_what_was_paid_for_it(): void
    {
        [$seller] = $this->seller();
        [$order] = $this->discountedOrder($seller);
        $amounts = fn () => OrderDetail::where('order_id', $order->id)->orderBy('product_id')->get()->map->refundableAmount()->all();

        $this->assertSame([60.0, 100.0], $amounts());
        // orders from before the discount was kept per item share it by price
        DB::table('order_details')->where('order_id', $order->id)->update(['coupon_discount' => null]);
        $this->assertSame([80.0, 80.0], $amounts());
        DB::table('orders')->where('id', $order->id)->update(['coupon_discount' => 0, 'grand_total' => 200]);
        $this->assertSame([100.0, 100.0], $amounts());
    }

    private function needsRefundAddon(): void
    {
        if (!addon_is_activated('refund_request')) {
            $this->markTestSkipped('The refund add-on is not installed in this database.');
        }
    }

    /** @dataProvider ways */
    public function test_a_refund_pays_back_what_the_customer_paid(string $way): void
    {
        $this->needsRefundAddon();
        [$seller, $shop] = $this->seller();
        [$order, $buyer] = $this->discountedOrder($seller);
        $this->actingAs($this->admin());
        $this->post(route('orders.update_payment_status'), ['order_id' => $order->id, 'status' => 'paid']);
        $this->post(route('orders.update_delivery_status'), ['order_id' => $order->id, 'status' => 'delivered']);
        $this->assertSame(160.0, $this->owed($shop));
        $item = $order->orderDetails()->orderBy('product_id')->value('id');

        if ($way === 'web') {
            $this->actingAs($buyer)->post(route('refund_request_send', $item), ['reason' => 'x']);
        } else {
            Sanctum::actingAs($buyer);
            $this->withHeaders(self::API)->postJson('/api/v2/refund-request/send', ['id' => $item, 'reason' => 'x'])->assertJson(['success' => true]);
        }
        $request = DB::table('refund_requests')->where('order_detail_id', $item)->first();
        $this->assertEquals(60, $request->refund_amount);

        // a request made before the fix still carries the full price
        DB::table('refund_requests')->where('id', $request->id)->update(['refund_amount' => 100, 'seller_approval' => 1]);
        $this->actingAs($this->admin())->post(route('refund_request_money_by_admin'), ['refund_id' => $request->id]);
        $this->assertEquals([60, 100, 60], [$buyer->fresh()->balance, $this->owed($shop), DB::table('refund_requests')->where('id', $request->id)->value('refund_amount')]);
    }

    public function test_a_rejected_refund_is_not_paid_and_a_paid_one_is_not_rejected(): void
    {
        $this->needsRefundAddon();
        [$seller, $shop] = $this->seller();
        [$order, $buyer] = $this->discountedOrder($seller);
        $request = fn (int $status) => DB::table('refund_requests')->insertGetId(['user_id' => $buyer->id, 'order_id' => $order->id,
            'order_detail_id' => $order->orderDetails()->value('id'), 'seller_id' => $seller->id, 'seller_approval' => 1, 'admin_approval' => $status,
            'refund_amount' => 60, 'reason' => 'x', 'admin_seen' => 1, 'refund_status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->admin());

        $this->post(route('refund_request_money_by_admin'), ['refund_id' => $request(2)]);
        $this->assertEquals([0, 0], [$buyer->fresh()->balance, $this->owed($shop)]);

        $paid = $request(1);
        $this->post(route('admin.reject_refund_request'), ['refund_id' => $paid, 'reject_reason' => 'x']);
        $this->assertSame(1, (int) DB::table('refund_requests')->where('id', $paid)->value('refund_status'));
    }
}
