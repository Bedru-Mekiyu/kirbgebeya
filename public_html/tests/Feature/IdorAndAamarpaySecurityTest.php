<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IdorAndAamarpaySecurityTest extends TestCase
{
    use \Tests\Feature\Concerns\SwitchesOnPaymentGateways;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
        $this->switchOnPaymentGateways();
    }

    public function test_customer_cannot_download_other_customers_invoice_or_view_order()
    {
        $otherOrder = Order::firstOrFail();
        $attacker = User::where('user_type', 'customer')
            ->where('id', '!=', $otherOrder->user_id)
            ->firstOrFail();

        $this->actingAs($attacker)
            ->get('/invoice/' . $otherOrder->id)
            ->assertStatus(403);

        $this->actingAs($attacker)
            ->get('/purchase_history/details/' . encrypt($otherOrder->id))
            ->assertStatus(403);

        $this->actingAs($attacker)
            ->get('/re-order/' . encrypt($otherOrder->id))
            ->assertStatus(403);

        Sanctum::actingAs($attacker);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->get('/api/v2/invoice/download/' . $otherOrder->id)
            ->assertStatus(403);
    }

    public function test_seller_cannot_download_other_sellers_invoice()
    {
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        $otherOrder = Order::where('seller_id', '!=', $seller->id)->firstOrFail();

        $this->actingAs($seller)
            ->get('/seller/invoice/' . $otherOrder->id)
            ->assertStatus(403);
    }

    public function test_customer_cannot_access_modify_or_inject_other_users_addresses()
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $adminAddress = new Address();
        $adminAddress->user_id = $admin->id;
        $adminAddress->address = 'Admin Secret HQ';
        $adminAddress->country_id = 1;
        $adminAddress->state_id = 1;
        $adminAddress->city_id = 1;
        $adminAddress->postal_code = '1000';
        $adminAddress->phone = '+251900000000';
        $adminAddress->set_default = 0;
        $adminAddress->save();

        // Customer cannot pass customer_id to inject an address onto admin's account
        $this->actingAs($customer)->post(route('addresses.store'), [
            'customer_id' => $admin->id,
            'address' => 'Injected Address',
            'country_id' => 1,
            'state_id' => 1,
            'city_id' => 1,
            'postal_code' => '1000',
            'phone' => '+251911111111',
        ]);
        $this->assertDatabaseMissing('addresses', [
            'user_id' => $admin->id,
            'address' => 'Injected Address',
        ]);

        // Cross-user web IDOR attempts
        $this->actingAs($customer)->get(route('addresses.edit', $adminAddress->id))->assertStatus(403);
        $this->actingAs($customer)->post(route('addresses.update', $adminAddress->id), ['address' => 'Hacked'])->assertStatus(403);
        $this->actingAs($customer)->post(route('addresses.destroy', $adminAddress->id))->assertStatus(403);
        $this->actingAs($customer)->post(route('addresses.set_default', $adminAddress->id))->assertStatus(403);

        // Cross-user seller IDOR attempt
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        $this->actingAs($seller)->get('/seller/addresses/' . $adminAddress->id . '/edit')->assertStatus(403);
        $this->actingAs($seller)->post('/seller/addresses/destroy/' . $adminAddress->id)->assertStatus(403);

        // Cross-user API IDOR attempts
        Sanctum::actingAs($customer);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/user/shipping/update', [
                'id' => $adminAddress->id,
                'address' => 'API Hacked',
            ])->assertStatus(404);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/user/shipping/update-location', [
                'id' => $adminAddress->id,
                'latitude' => '0',
                'longitude' => '0',
            ])->assertStatus(404);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/user/shipping/make_default', [
                'id' => $adminAddress->id,
            ])->assertStatus(404);

        $adminAddress->refresh();
        $this->assertSame('Admin Secret HQ', $adminAddress->address);
        $this->assertSame(0, (int) $adminAddress->set_default);
    }

    public function test_aamarpay_success_requires_server_trxcheck_and_matching_amount()
    {
        $order = Order::where('payment_status', 'unpaid')->firstOrFail();
        $combinedOrderId = $order->combined_order_id;

        // 1. Forged request without credentials / mer_txnid must not mark order paid
        $this->post('/aamarpay/success', [
            'opt_a' => 'cart_payment',
            'opt_b' => $combinedOrderId,
        ])->assertRedirect(route('home'));

        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        // 2. With credentials configured and server returning underpaid amount -> rejected
        config([
            'services.aamarpay.store_id' => 'teststore',
            'services.aamarpay.signature_key' => 'testkey',
        ]);
        putenv('AAMARPAY_STORE_ID=teststore');
        $_ENV['AAMARPAY_STORE_ID'] = 'teststore';
        putenv('AAMARPAY_SIGNATURE_KEY=testkey');
        $_ENV['AAMARPAY_SIGNATURE_KEY'] = 'testkey';

        Http::fake([
            '*trxcheck*' => Http::response([
                'pay_status' => 'Successful',
                'mer_txnid' => 'TXN-UNDERPAID',
                'amount' => '1.00',
                'opt_a' => 'cart_payment',
                'opt_b' => (string) $combinedOrderId,
                'opt_c' => 'null',
            ], 200),
        ]);

        $this->post('/aamarpay/success', [
            'mer_txnid' => 'TXN-UNDERPAID',
            'opt_a' => 'cart_payment',
            'opt_b' => $combinedOrderId,
        ])->assertRedirect(route('home'));

        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);
    }
}
