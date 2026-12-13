<?php

namespace Tests\Feature;

use App\Models\CombinedOrder;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SslcommerzSecurityTest extends TestCase
{
    use \Tests\Feature\Concerns\SwitchesOnPaymentGateways;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->switchOnPaymentGateways();
    }

    protected function tearDown(): void
    {
        putenv('SSLCZ_STORE_ID=');
        putenv('SSLCZ_STORE_PASSWD=');
        unset($_ENV['SSLCZ_STORE_ID'], $_ENV['SSLCZ_STORE_PASSWD']);
        config([
            'services.sslcommerz.store_id' => '',
            'services.sslcommerz.store_pass' => '',
        ]);
        parent::tearDown();
    }

    private function signSslcommerzPayload(array $data, string $storePassword): array
    {
        $keys = array_keys($data);
        $data['verify_key'] = implode(',', $keys);

        $hashInput = $data;
        unset($hashInput['verify_key']);
        $hashInput['store_passwd'] = md5($storePassword);
        ksort($hashInput);

        $pairs = [];
        foreach ($hashInput as $key => $value) {
            $pairs[] = $key . '=' . $value;
        }
        $data['verify_sign'] = md5(implode('&', $pairs));

        return $data;
    }

    private function setSslcommerzCredentials(string $storeId = 'test_store', string $storePass = 'test_secret_pass'): void
    {
        putenv('SSLCZ_STORE_ID=' . $storeId);
        $_ENV['SSLCZ_STORE_ID'] = $storeId;
        putenv('SSLCZ_STORE_PASSWD=' . $storePass);
        $_ENV['SSLCZ_STORE_PASSWD'] = $storePass;
        config([
            'services.sslcommerz.store_id' => $storeId,
            'services.sslcommerz.store_pass' => $storePass,
        ]);
    }

    public function test_web_sslcommerz_forged_callback_cannot_login_admin_or_credit_wallet()
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $initialBalance = (float) $admin->balance;

        // 1. Unauthenticated forged wallet callback without store credentials or signature
        $this->post('/sslcommerz/success', [
            'value_c' => 'wallet_payment',
            'value_d' => $admin->id,
            'value_b' => 99999,
        ])->assertRedirect(route('home'));

        $this->assertGuest();
        $admin->refresh();
        $this->assertEquals($initialBalance, (float) $admin->balance);

        // 2. Empty-secret signature forgery attempt must fail closed
        $forgedEmptySecret = $this->signSslcommerzPayload([
            'val_id' => 'VAL_EMPTY_SECRET',
            'tran_id' => 'TXN_EMPTY',
            'amount' => '99999.00',
            'currency' => 'BDT',
        ], '');
        $forgedEmptySecret['value_c'] = 'wallet_payment';
        $forgedEmptySecret['value_d'] = $admin->id;
        $forgedEmptySecret['value_b'] = 99999;

        $this->post('/sslcommerz/success', $forgedEmptySecret)
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $admin->refresh();
        $this->assertEquals($initialBalance, (float) $admin->balance);
    }

    public function test_web_sslcommerz_underpaid_cart_order_is_rejected_and_verified_wallet_does_not_persist_session()
    {
        $order = Order::where('payment_status', 'unpaid')->firstOrFail();
        $combinedOrder = CombinedOrder::findOrFail($order->combined_order_id);
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        $this->setSslcommerzCredentials('test_store', 'secret123');

        Http::fake([
            '*validationserverAPI.php*' => Http::sequence()
                ->push(json_encode([
                    'status' => 'VALID',
                    'val_id' => 'VAL_UNDERPAID_WEB',
                    'tran_id' => 'TXN_UNDERPAID_WEB',
                    'amount' => '1.00',
                    'currency_type' => 'BDT',
                    'currency_amount' => '1.00',
                    'value_a' => 'TXN_UNDERPAID_WEB',
                    'value_b' => (string) $combinedOrder->id,
                    'value_c' => 'cart_payment',
                    'value_d' => (string) $customer->id,
                ]), 200)
                ->push(json_encode([
                    'status' => 'VALID',
                    'val_id' => 'VAL_WALLET_VALID_WEB',
                    'tran_id' => 'TXN_WALLET_WEB',
                    'amount' => '125.00',
                    'currency_type' => 'BDT',
                    'currency_amount' => '125.00',
                    'value_a' => 'TXN_WALLET_WEB',
                    'value_b' => '125.00',
                    'value_c' => 'wallet_payment',
                    'value_d' => (string) $customer->id,
                ]), 200)
                ->push(json_encode([
                    'status' => 'VALID',
                    'val_id' => 'VAL_WALLET_VALID_WEB',
                    'tran_id' => 'TXN_WALLET_WEB',
                    'amount' => '125.00',
                    'currency_type' => 'BDT',
                    'currency_amount' => '125.00',
                    'value_a' => 'TXN_WALLET_WEB',
                    'value_b' => '125.00',
                    'value_c' => 'wallet_payment',
                    'value_d' => (string) $customer->id,
                ]), 200),
        ]);

        // Underpaid cart payment rejected
        $underpaidPayload = $this->signSslcommerzPayload([
            'val_id' => 'VAL_UNDERPAID_WEB',
            'tran_id' => 'TXN_UNDERPAID_WEB',
            'amount' => '1.00',
            'currency' => 'BDT',
        ], 'secret123');
        $underpaidPayload['value_c'] = 'cart_payment';
        $underpaidPayload['value_b'] = (string) $combinedOrder->id;

        $this->post('/sslcommerz/success', $underpaidPayload)->assertRedirect(route('home'));
        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        // Verified wallet payment credits verified amount WITHOUT creating persistent login cookie
        $validPayload = $this->signSslcommerzPayload([
            'val_id' => 'VAL_WALLET_VALID_WEB',
            'tran_id' => 'TXN_WALLET_WEB',
            'amount' => '125.00',
            'currency' => 'BDT',
        ], 'secret123');
        // Tamper request params; controller must ignore them and use verified server response
        $validPayload['value_b'] = '999999';
        $validPayload['value_d'] = (string) User::where('email', 'admin@example.com')->firstOrFail()->id;

        $this->post('/sslcommerz/success', $validPayload)->assertRedirect(route('wallet.index'));

        $customer->refresh();
        $this->assertEquals($initialBalance + 125.0, (float) $customer->balance);

        // Ensure no persistent session was logged in on the caller
        $this->get('/wallet')->assertRedirect(route('user.login'));

        // Replay of the exact same val_id must not double-credit
        $this->post('/sslcommerz/success', $validPayload)->assertRedirect(route('home'));
        $customer->refresh();
        $this->assertEquals($initialBalance + 125.0, (float) $customer->balance);
    }

    public function test_api_sslcommerz_forged_and_replayed_callbacks_are_blocked()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $order = Order::where('payment_status', 'unpaid')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        // 1. Unauthenticated forged wallet credit request without signature/API validation
        $this->postJson('/api/v2/sslcommerz/success', [
            'value_a' => $customer->id,
            'value_b' => 'sslcommerz',
            'value_c' => 'wallet_payment',
            'value_d' => 50000,
        ])->assertStatus(400)
            ->assertJson(['result' => false]);

        $customer->refresh();
        $this->assertEquals($initialBalance, (float) $customer->balance);

        // 2. Underpaid cart order via API must fail
        $this->setSslcommerzCredentials('test_store', 'secret123');

        Http::fake([
            '*validationserverAPI.php*' => Http::sequence()
                ->push(json_encode([
                    'status' => 'VALID',
                    'val_id' => 'VAL_API_UNDERPAID',
                    'tran_id' => 'TXN_API_1',
                    'amount' => '1.00',
                    'currency_type' => 'BDT',
                    'currency_amount' => '1.00',
                    'value_a' => (string) $customer->id,
                    'value_b' => (string) $order->combined_order_id,
                    'value_c' => 'cart_payment',
                    'value_d' => '1.00',
                ]), 200)
                ->push(json_encode([
                    'status' => 'VALID',
                    'val_id' => 'VAL_API_WALLET_OK',
                    'tran_id' => 'TXN_API_2',
                    'amount' => '80.00',
                    'currency_type' => 'BDT',
                    'currency_amount' => '80.00',
                    'value_a' => (string) $customer->id,
                    'value_b' => 'sslcommerz',
                    'value_c' => 'wallet_payment',
                    'value_d' => '80.00',
                ]), 200)
                ->push(json_encode([
                    'status' => 'VALID',
                    'val_id' => 'VAL_API_WALLET_OK',
                    'tran_id' => 'TXN_API_2',
                    'amount' => '80.00',
                    'currency_type' => 'BDT',
                    'currency_amount' => '80.00',
                    'value_a' => (string) $customer->id,
                    'value_b' => 'sslcommerz',
                    'value_c' => 'wallet_payment',
                    'value_d' => '80.00',
                ]), 200),
        ]);

        $underpaidApiPayload = $this->signSslcommerzPayload([
            'val_id' => 'VAL_API_UNDERPAID',
            'tran_id' => 'TXN_API_1',
            'amount' => '1.00',
            'currency' => 'BDT',
        ], 'secret123');

        $this->postJson('/api/v2/sslcommerz/success', $underpaidApiPayload)->assertStatus(400);
        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        // 3. Valid wallet payment succeeds once; replay returns 409 and does not double-credit
        $validApiPayload = $this->signSslcommerzPayload([
            'val_id' => 'VAL_API_WALLET_OK',
            'tran_id' => 'TXN_API_2',
            'amount' => '80.00',
            'currency' => 'BDT',
        ], 'secret123');
        $validApiPayload['value_d'] = '999999'; // tampered request field ignored

        $this->postJson('/api/v2/sslcommerz/success', $validApiPayload)
            ->assertStatus(200)
            ->assertJson(['result' => true]);

        $customer->refresh();
        $this->assertEquals($initialBalance + 80.0, (float) $customer->balance);

        $this->postJson('/api/v2/sslcommerz/success', $validApiPayload)
            ->assertStatus(409)
            ->assertJson(['result' => false]);

        $customer->refresh();
        $this->assertEquals($initialBalance + 80.0, (float) $customer->balance);
    }
}
