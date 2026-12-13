<?php

namespace Tests\Feature;

use App\Models\CombinedOrder;
use App\Models\Order;
use App\Models\User;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ApiV2PaymentSecurityTest extends TestCase
{
    use \Tests\Feature\Concerns\SwitchesOnPaymentGateways;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
        $this->switchOnPaymentGateways();
    }

    protected function tearDown(): void
    {
        foreach ([
            'AAMARPAY_STORE_ID',
            'AAMARPAY_SIGNATURE_KEY',
            'PAYSTACK_SECRET_KEY',
            'RAZOR_KEY',
            'RAZOR_SECRET',
            'BKASH_CHECKOUT_APP_KEY',
        ] as $key) {
            putenv($key . '=');
            unset($_ENV[$key]);
        }
        config([
            'services.aamarpay.store_id' => null,
            'services.aamarpay.signature_key' => null,
            'services.paystack.secret_key' => null,
            'services.razorpay.key' => null,
            'services.razorpay.secret' => null,
            'services.bkash.app_key' => null,
        ]);
        parent::tearDown();
    }

    private function setEnvVar(string $key, string $value): void
    {
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $configMap = [
            'AAMARPAY_STORE_ID' => 'services.aamarpay.store_id',
            'AAMARPAY_SIGNATURE_KEY' => 'services.aamarpay.signature_key',
            'PAYSTACK_SECRET_KEY' => 'services.paystack.secret_key',
            'RAZOR_KEY' => 'services.razorpay.key',
            'RAZOR_SECRET' => 'services.razorpay.secret',
            'BKASH_CHECKOUT_APP_KEY' => 'services.bkash.app_key',
        ];
        if (isset($configMap[$key])) {
            config([$configMap[$key] => $value]);
        }
    }

    public function test_api_aamarpay_success_blocks_forged_underpaid_and_replayed_requests()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $order = Order::where('payment_status', 'unpaid')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        // Forged request without creds
        $this->postJson('/api/v2/amarpay/success', [
            'opt_a' => 'wallet_payment',
            'opt_d' => $customer->id,
            'amount' => 99999,
        ])->assertStatus(400);

        $customer->refresh();
        $this->assertEquals($initialBalance, (float) $customer->balance);

        $this->setEnvVar('AAMARPAY_STORE_ID', 'store_api');
        $this->setEnvVar('AAMARPAY_SIGNATURE_KEY', 'sig_api');

        Http::fake([
            '*trxcheck*' => Http::sequence()
                ->push([
                    'pay_status' => 'Successful',
                    'mer_txnid' => 'AMAR_UNDERPAID',
                    'amount' => '1.00',
                    'opt_a' => 'cart_payment',
                    'opt_b' => (string) $order->combined_order_id,
                ], 200)
                ->push([
                    'pay_status' => 'Successful',
                    'mer_txnid' => 'AMAR_WALLET_OK',
                    'amount' => '60.00',
                    'opt_a' => 'wallet_payment',
                    'opt_d' => (string) $customer->id,
                ], 200)
                ->push([
                    'pay_status' => 'Successful',
                    'mer_txnid' => 'AMAR_WALLET_OK',
                    'amount' => '60.00',
                    'opt_a' => 'wallet_payment',
                    'opt_d' => (string) $customer->id,
                ], 200),
        ]);

        // Underpaid order blocked
        $this->postJson('/api/v2/amarpay/success', [
            'mer_txnid' => 'AMAR_UNDERPAID',
            'opt_a' => 'cart_payment',
            'opt_b' => $order->combined_order_id,
        ])->assertStatus(400);
        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        // Verified wallet payment succeeds once using server amount; replay returns 409
        $this->postJson('/api/v2/amarpay/success', [
            'mer_txnid' => 'AMAR_WALLET_OK',
            'opt_a' => 'wallet_payment',
            'opt_d' => $customer->id,
            'amount' => 99999,
        ])->assertStatus(200)->assertJson(['result' => true]);

        $customer->refresh();
        $this->assertEquals($initialBalance + 60.0, (float) $customer->balance);

        $this->postJson('/api/v2/amarpay/success', [
            'mer_txnid' => 'AMAR_WALLET_OK',
        ])->assertStatus(409);

        $customer->refresh();
        $this->assertEquals($initialBalance + 60.0, (float) $customer->balance);
    }

    public function test_api_paystack_success_requires_paystack_verify_and_prevents_replay()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $order = Order::where('payment_status', 'unpaid')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        // Forged request without secret/verify
        $this->postJson('/api/v2/paystack/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'amount' => 50000,
            'payment_details' => json_encode(['reference' => 'fake_ref']),
        ])->assertStatus(400);

        $this->setEnvVar('PAYSTACK_SECRET_KEY', 'sk_test_paystack');

        Http::fake([
            'api.paystack.co/transaction/verify/*' => Http::sequence()
                ->push(['status' => true, 'data' => ['status' => 'success', 'reference' => 'PS_UNDERPAID', 'amount' => 100]], 200)
                ->push(['status' => true, 'data' => ['status' => 'success', 'reference' => 'PS_WALLET_OK', 'amount' => 7500]], 200)
                ->push(['status' => true, 'data' => ['status' => 'success', 'reference' => 'PS_WALLET_OK', 'amount' => 7500]], 200),
        ]);

        // Underpaid cart order blocked
        $this->postJson('/api/v2/paystack/success', [
            'payment_type' => 'cart_payment',
            'combined_order_id' => $order->combined_order_id,
            'payment_details' => json_encode(['reference' => 'PS_UNDERPAID']),
        ])->assertStatus(400);
        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        // Verified wallet succeeds with 75.00 (7500 kobo), replay blocked with 409
        $this->postJson('/api/v2/paystack/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'amount' => 99999,
            'payment_details' => json_encode(['reference' => 'PS_WALLET_OK']),
        ])->assertStatus(200)->assertJson(['result' => true]);

        $customer->refresh();
        $this->assertEquals($initialBalance + 75.0, (float) $customer->balance);

        $this->postJson('/api/v2/paystack/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'payment_details' => json_encode(['reference' => 'PS_WALLET_OK']),
        ])->assertStatus(409);
    }

    public function test_api_razorpay_success_requires_captured_api_verification_and_prevents_replay()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        $this->postJson('/api/v2/razorpay/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'amount' => 50000,
            'payment_details' => json_encode(['id' => 'pay_forged']),
        ])->assertStatus(400);

        $this->setEnvVar('RAZOR_KEY', 'rzp_test_key');
        $this->setEnvVar('RAZOR_SECRET', 'rzp_test_secret');

        Http::fake([
            'api.razorpay.com/v1/payments/*' => Http::sequence()
                ->push(['id' => 'pay_auth_only', 'status' => 'authorized', 'amount' => 5000], 200)
                ->push(['id' => 'pay_cap_ok', 'status' => 'captured', 'amount' => 11000], 200)
                ->push(['id' => 'pay_cap_ok', 'status' => 'captured', 'amount' => 11000], 200),
        ]);

        // Uncaptured payment rejected
        $this->postJson('/api/v2/razorpay/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'payment_details' => json_encode(['id' => 'pay_auth_only']),
        ])->assertStatus(400);

        // Captured payment credits 110.00 once and blocks replay
        $this->postJson('/api/v2/razorpay/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'amount' => 99999,
            'payment_details' => json_encode(['id' => 'pay_cap_ok']),
        ])->assertStatus(200)->assertJson(['result' => true]);

        $customer->refresh();
        $this->assertEquals($initialBalance + 110.0, (float) $customer->balance);

        $this->postJson('/api/v2/razorpay/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'payment_details' => json_encode(['id' => 'pay_cap_ok']),
        ])->assertStatus(409);
    }

    public function test_api_iyzico_success_blocks_forged_and_replayed_requests()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        // Real unmocked verifier rejects missing token/credentials
        $this->postJson('/api/v2/iyzico/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'amount' => 99999,
            'payment_details' => '{}',
        ])->assertStatus(400);

        // Partial mock only for Iyzipay SDK call; settlement & replay guard remain real
        $mock = \Mockery::mock(PaymentVerificationUtility::class)->makePartial();
        $mock->shouldReceive('verifyIyzico')
            ->with('IYZ_TOKEN_OK')
            ->andReturn([
                'token' => 'IYZ_TOKEN_OK',
                'paymentId' => 'IYZ_PAY_1',
                'paidPrice' => 45.0,
                'raw' => json_encode(['paymentId' => 'IYZ_PAY_1', 'status' => 'success']),
            ]);
        $this->app->instance(PaymentVerificationUtility::class, $mock);

        $this->postJson('/api/v2/iyzico/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'amount' => 99999,
            'payment_details' => json_encode(['token' => 'IYZ_TOKEN_OK']),
        ])->assertStatus(200)->assertJson(['result' => true]);

        $customer->refresh();
        $this->assertEquals($initialBalance + 45.0, (float) $customer->balance);

        $this->postJson('/api/v2/iyzico/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'payment_details' => json_encode(['token' => 'IYZ_TOKEN_OK']),
        ])->assertStatus(409);
    }

    public function test_api_bkash_and_nagad_require_gateway_verification_and_block_replay()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        // Forged bkash/process & bkash/success & nagad/process rejected
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/bkash/api/process', [
                'payment_type' => 'wallet_payment',
                'user_id' => $customer->id,
                'amount' => 50000,
                'token' => 'tok',
                'payment_id' => 'BK_FORGED',
            ])->assertStatus(400);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/nagad/process', [
                'payment_type' => 'wallet_payment',
                'user_id' => $customer->id,
                'amount' => 50000,
                'payment_details' => json_encode(['paymentRefId' => 'NAG_FORGED']),
            ])->assertStatus(400);

        $this->setEnvVar('BKASH_CHECKOUT_APP_KEY', 'bkash_key');

        Http::fake([
            '*checkout/execute' => Http::sequence()
                ->push(['statusCode' => '0000', 'transactionStatus' => 'Failed', 'paymentID' => 'BK_FAIL', 'amount' => '50'], 200)
                ->push(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'paymentID' => 'BK_OK', 'amount' => '55.00'], 200)
                ->push(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'paymentID' => 'BK_OK', 'amount' => '55.00'], 200),
            '*api/dfs/verify/payment/*' => Http::sequence()
                ->push(['status' => 'Success', 'paymentRefId' => 'NAG_OK', 'amount' => '40.00'], 200)
                ->push(['status' => 'Success', 'paymentRefId' => 'NAG_OK', 'amount' => '40.00'], 200),
        ]);

        // Failed statusCode/transactionStatus must NOT settle
        $this->postJson('/api/v2/bkash/api/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'token' => 'tok',
            'payment_id' => 'BK_FAIL',
        ])->assertStatus(400);

        // Completed bKash payment settles 55.00 once; replay -> 409
        $this->postJson('/api/v2/bkash/api/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'amount' => 99999,
            'token' => 'tok',
            'payment_id' => 'BK_OK',
        ])->assertStatus(200);

        $this->postJson('/api/v2/bkash/api/success', [
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'token' => 'tok',
            'payment_id' => 'BK_OK',
        ])->assertStatus(409);

        // Completed Nagad payment settles 40.00 once; replay -> 409
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/nagad/process', [
                'payment_type' => 'wallet_payment',
                'user_id' => $customer->id,
                'amount' => 99999,
                'payment_details' => json_encode(['paymentRefId' => 'NAG_OK']),
            ])->assertStatus(200);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/nagad/process', [
                'payment_type' => 'wallet_payment',
                'user_id' => $customer->id,
                'payment_details' => json_encode(['paymentRefId' => 'NAG_OK']),
            ])->assertStatus(409);

        $customer->refresh();
        $this->assertEquals($initialBalance + 95.0, (float) $customer->balance);
    }

    public function test_api_online_pay_success_requires_valid_cryptographic_signature_and_blocks_replay()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        // Unsigned request with valid System-Key must return 403
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->get('/api/v2/online-pay/success?payment_type=wallet_payment&user_id=' . $customer->id . '&amount=99999&tx_ref=FAKE_1')
            ->assertStatus(403);

        $signedUrl = URL::temporarySignedRoute('api.online_pay.success', now()->addMinutes(5), [
            'payment_method' => 'Instamojo',
            'payment_type' => 'wallet_payment',
            'user_id' => $customer->id,
            'amount' => 35.0,
            'tx_ref' => 'instamojo:MOJO_1',
            'payment_details' => json_encode(['id' => 'MOJO_1']),
        ]);

        // Tampered signed URL must return 403
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->get(str_replace('amount=35', 'amount=99999', $signedUrl))
            ->assertStatus(403);

        // Valid signed URL settles once and redirects to done; replay redirects to failed without double credit
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->get($signedUrl)
            ->assertRedirect(url('api/v2/online-pay/done'));

        $customer->refresh();
        $this->assertEquals($initialBalance + 35.0, (float) $customer->balance);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->get($signedUrl)
            ->assertRedirect(url('api/v2/online-pay/failed'));

        $customer->refresh();
        $this->assertEquals($initialBalance + 35.0, (float) $customer->balance);
    }
}
