<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\MakesSellers;
use Tests\TestCase;

/** The store's own delivery staff: who may do what, and where the cash and fees go. */
class DeliveryStaffTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('delivery_staff_enabled', 1);
        $this->setting('delivery_staff_fee', 30);
        $this->setting('product_manage_by_admin', 1);
    }

    private function setting(string $type, $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        Cache::forget('business_settings');
        Cache::forget('business_settings_map');
        app()->forgetInstance('kirb_settings_map');
    }

    private function admin(): User
    {
        return User::where('user_type', 'admin')->firstOrFail();
    }

    private function account(string $type, string $name): User
    {
        $user = User::create(['name' => $name, 'email' => $type . '-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill(['user_type' => $type, 'email_verified_at' => now()])->save();

        return $user;
    }

    private function driver(string $name = 'Driver One'): User
    {
        $driver = $this->account('delivery_boy', $name);
        DB::table('delivery_boys')->insert(['user_id' => $driver->id, 'total_collection' => 0, 'total_earning' => 0]);

        return $driver;
    }

    private function order(?User $driver = null, array $with = []): Order
    {
        [$seller] = $this->seller();
        $buyer = $this->account('customer', 'Buyer Person');
        $order = new Order();
        $order->forceFill($with + [
            'user_id' => $buyer->id, 'seller_id' => $seller->id, 'code' => 'DLV-' . uniqid(), 'grand_total' => 100, 'date' => time(),
            'payment_type' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'delivery_status' => 'confirmed',
            'shipping_address' => json_encode(['name' => 'Buyer Person', 'phone' => '0911223344', 'address' => 'Bole road 7', 'city' => 'Addis Ababa', 'postal_code' => '1000', 'country' => 'Ethiopia']),
            'assign_delivery_boy' => optional($driver)->id,
        ])->save();
        DB::table('order_details')->insert(['order_id' => $order->id, 'seller_id' => $seller->id, 'product_id' => $this->product($seller),
            'price' => 100, 'quantity' => 1, 'payment_status' => $order->payment_status, 'delivery_status' => $order->delivery_status,
            'created_at' => now(), 'updated_at' => now()]);

        return $order;
    }

    private function move(User $driver, Order $order, string $status)
    {
        return $this->actingAs($driver)->post(route('delivery.status', $order->id), ['status' => $status]);
    }

    private function balances(User $driver): array
    {
        $row = DB::table('delivery_boys')->where('user_id', $driver->id)->first();

        return [(float) $row->total_collection, (float) $row->total_earning];
    }

    public function test_admin_adds_a_driver_who_can_then_see_the_delivery_pages(): void
    {
        $email = 'new-driver-' . uniqid() . '@localhost.test';
        $this->actingAs($this->admin())->post(route('delivery-staff.store'),
            ['name' => 'New Driver', 'email' => $email, 'phone' => '0911000001', 'password' => 'Driver-pass-1'])->assertSessionHasNoErrors();

        $driver = User::where('email', $email)->firstOrFail();
        $this->assertSame('delivery_boy', $driver->user_type);
        $this->assertDatabaseHas('delivery_boys', ['user_id' => $driver->id]);
        $this->actingAs($this->admin())->get(route('delivery-staff.index'))->assertOk()->assertSee('New Driver');
        $this->actingAs($this->admin())->get(route('delivery-staff.show', $driver->id))->assertOk()->assertSee($email);
        $this->actingAs($driver)->get(route('delivery.index'))->assertOk();
    }

    public function test_sellers_and_customers_cannot_manage_drivers(): void
    {
        [$seller] = $this->seller();
        foreach ([$seller, $this->account('customer', 'C')] as $user) {
            $this->actingAs($user)->get(route('delivery-staff.index'))->assertNotFound();
            $this->actingAs($user)->post(route('delivery-staff.store'), ['name' => 'X', 'email' => 'x@localhost.test', 'phone' => '1', 'password' => 'Driver-pass-1'])->assertNotFound();
            $this->actingAs($user)->get(route('delivery.index'))->assertNotFound();
        }
    }

    public function test_the_driver_pages_are_off_until_the_store_switches_delivery_on(): void
    {
        $driver = $this->driver();
        $order = $this->order($driver);
        $this->setting('delivery_staff_enabled', 0);

        $this->actingAs($driver)->get(route('delivery.index'))->assertNotFound();
        $this->move($driver, $order, 'picked_up')->assertNotFound();
        $this->actingAs($this->admin())->post(route('delivery-staff.assign'), ['order_id' => $order->id, 'delivery_boy' => $driver->id])->assertNotFound();
    }

    public function test_admin_assigns_only_an_active_driver_to_an_unfinished_order(): void
    {
        $driver = $this->driver();
        $order = $this->order();
        $assign = fn ($o, $id) => $this->actingAs($this->admin())->post(route('delivery-staff.assign'), ['order_id' => $o->id, 'delivery_boy' => $id]);

        $assign($order, $driver->id)->assertOk();
        $this->assertSame($driver->id, (int) $order->fresh()->assign_delivery_boy);

        $assign($order, $order->user_id)->assertStatus(422);
        DB::table('users')->where('id', $driver->id)->update(['banned' => 1]);
        $assign($this->order(), $driver->id)->assertStatus(422);
        $assign($this->order(null, ['delivery_status' => 'delivered']), $this->driver('Two')->id)->assertStatus(422);
    }

    public function test_a_driver_sees_only_their_own_orders(): void
    {
        [$mine, $other] = [$this->driver('Mine'), $this->driver('Other')];
        $order = $this->order($mine);

        $this->actingAs($mine)->get(route('delivery.show', $order->id))->assertOk()->assertSee('0911223344')->assertSee('Bole road 7');
        $this->actingAs($mine)->get(route('delivery.index'))->assertSee($order->code);
        $this->actingAs($other)->get(route('delivery.index'))->assertDontSee($order->code);
        $this->actingAs($other)->get(route('delivery.show', $order->id))->assertNotFound();
        $this->move($other, $order, 'delivered')->assertNotFound();
        $this->actingAs($other)->post(route('delivery.cancel_request', $order->id))->assertNotFound();
        $this->assertSame('confirmed', $order->fresh()->delivery_status);
    }

    public function test_a_driver_moves_an_order_forward_only_and_never_cancels_it(): void
    {
        $driver = $this->driver();
        $order = $this->order($driver);

        $this->move($driver, $order, 'on_the_way')->assertRedirect();
        $this->assertSame('on_the_way', $order->fresh()->delivery_status);
        $this->assertSame('on_the_way', DB::table('order_details')->where('order_id', $order->id)->value('delivery_status'));

        $this->move($driver, $order, 'picked_up')->assertStatus(422);
        $this->move($driver, $order, 'cancelled')->assertSessionHasErrors('status');
        $this->assertSame('on_the_way', $order->fresh()->delivery_status);
    }

    public function test_delivering_a_cash_order_records_the_cash_and_the_fee_once(): void
    {
        $driver = $this->driver();
        $order = $this->order($driver);
        $owed = fn () => (float) DB::table('shops')->where('user_id', $order->seller_id)->value('admin_to_pay');
        $before = $owed();

        $this->move($driver, $order, 'delivered')->assertRedirect();
        $this->move($driver, $order, 'delivered');

        $fresh = $order->fresh();
        $this->assertSame(['delivered', 'paid', 1], [$fresh->delivery_status, $fresh->payment_status, (int) $fresh->commission_calculated]);
        $this->assertSame('paid', DB::table('order_details')->where('order_id', $order->id)->value('payment_status'));
        $this->assertSame([100.0, 30.0], $this->balances($driver));
        $this->assertSame(1, DB::table('delivery_histories')->where('order_id', $order->id)->count());
        $this->assertSame(1, DB::table('commission_histories')->where('order_id', $order->id)->count());
        // the store holds the cash, so it now owes the seller their share
        $share = (float) DB::table('commission_histories')->where('order_id', $order->id)->value('seller_earning');
        $this->assertGreaterThan(0, $share);
        $this->assertEqualsWithDelta($before + $share, $owed(), 0.01);
    }

    public function test_delivering_an_order_already_paid_online_adds_no_cash(): void
    {
        $driver = $this->driver();
        $order = $this->order($driver, ['payment_type' => 'chapa', 'payment_status' => 'paid']);

        $this->move($driver, $order, 'delivered');

        $this->assertSame([0.0, 30.0], $this->balances($driver));
    }

    public function test_admin_records_cash_and_pay_but_never_more_than_is_owed_or_less_than_nothing(): void
    {
        $driver = $this->driver();
        DB::table('delivery_boys')->where('user_id', $driver->id)->update(['total_collection' => 100, 'total_earning' => 30]);
        $admin = $this->admin();
        $collect = fn ($amount) => $this->actingAs($admin)->post(route('delivery-staff.collect', $driver->id), ['amount' => $amount]);
        $pay = fn ($amount) => $this->actingAs($admin)->post(route('delivery-staff.pay', $driver->id), ['amount' => $amount]);

        foreach ([-50, 0, 101, 'abc'] as $amount) {
            $collect($amount);
        }
        foreach ([-50, 31] as $amount) {
            $pay($amount);
        }
        $this->assertSame([100.0, 30.0], $this->balances($driver));

        $collect(60)->assertSessionHasNoErrors();
        $pay(30)->assertSessionHasNoErrors();
        $this->assertSame([40.0, 0.0], $this->balances($driver));
        $this->assertDatabaseHas('delivery_boy_collections', ['user_id' => $driver->id, 'collection_amount' => 60]);
        $this->assertDatabaseHas('delivery_boy_payments', ['user_id' => $driver->id, 'payment' => 30]);
        $this->actingAs($admin)->get(route('delivery-staff.show', $driver->id))->assertOk()->assertSee('60');
    }

    public function test_a_cancel_request_reaches_the_admin_and_is_cleared_by_reassigning(): void
    {
        $driver = $this->driver();
        $order = $this->order($driver);

        $this->actingAs($driver)->post(route('delivery.cancel_request', $order->id))->assertRedirect();
        $this->assertSame(1, (int) $order->fresh()->cancel_request);
        $this->actingAs($this->admin())->get(route('delivery-staff.index'))->assertSee($order->code);

        $this->actingAs($this->admin())->post(route('delivery-staff.assign'), ['order_id' => $order->id, 'delivery_boy' => $this->driver('Two')->id]);
        $this->assertSame(0, (int) $order->fresh()->cancel_request);
    }

    public function test_the_customer_sees_who_is_delivering_until_it_arrives(): void
    {
        $driver = $this->driver('Abebe Courier');
        DB::table('users')->where('id', $driver->id)->update(['phone' => '0922334455']);
        $order = $this->order($driver, ['delivery_status' => 'on_the_way']);
        $buyer = User::findOrFail($order->user_id);
        $page = fn () => $this->actingAs($buyer)->get(route('purchase_history.details', encrypt($order->id)))->assertOk();

        $page()->assertSee('Abebe Courier')->assertSee('0922334455');
        $order->forceFill(['delivery_status' => 'delivered'])->save();
        $page()->assertDontSee('0922334455');
    }

    public function test_admin_switches_delivery_on_and_sets_the_fee(): void
    {
        $this->setting('delivery_staff_enabled', 0);
        $this->actingAs($this->admin())->post(route('delivery-staff.settings'), ['enabled' => 1, 'fee' => 45])->assertSessionHasNoErrors();

        $this->assertEquals(1, get_setting('delivery_staff_enabled'));
        $this->assertEquals(45, get_setting('delivery_staff_fee'));
        $this->actingAs($this->admin())->post(route('delivery-staff.settings'), ['fee' => -1])->assertSessionHasErrors('fee');
    }

    public function test_the_app_status_endpoint_does_not_let_a_driver_cancel_an_order(): void
    {
        $driver = $this->driver();
        $order = $this->order($driver);
        \Laravel\Sanctum\Sanctum::actingAs($driver);
        config(['app.system_key' => 'test-system-key']);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/delivery-boy/change-delivery-status', ['order_id' => $order->id, 'status' => 'cancelled'])
            ->assertStatus(422);

        $this->assertSame('confirmed', $order->fresh()->delivery_status);
    }

    public function test_a_store_driver_is_not_given_a_sellers_order_while_sellers_deliver_their_own(): void
    {
        $this->setting('product_manage_by_admin', 0);
        $order = $this->order();

        $this->actingAs($this->admin())->post(route('delivery-staff.assign'), ['order_id' => $order->id, 'delivery_boy' => $this->driver()->id])
            ->assertStatus(422);

        $this->assertNull($order->fresh()->assign_delivery_boy);
    }

    public function test_a_driver_never_reaches_a_broken_account_page(): void
    {
        $driver = $this->driver();
        foreach (['dashboard', 'profile'] as $page) {
            $this->actingAs($driver)->get(route($page))->assertRedirect(route('delivery.index'));
        }

        $this->setting('delivery_staff_enabled', 0);
        foreach (['dashboard', 'profile'] as $page) {
            $this->actingAs($driver)->get(route($page))->assertRedirect(route('home'));
        }
    }
}
