<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PaymentBackdoorAndPhonepeSecurityTest extends TestCase
{
    use \Tests\Feature\Concerns\SwitchesOnPaymentGateways;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.system_key' => 'test-system-key',
            'services.phonepe.salt_key' => 'test-phonepe-salt',
            'services.phonepe.salt_index' => '1',
            'services.phonepe.merchant_id' => 'TESTMERCHANT',
        ]);
        putenv('PHONEPE_SALT_KEY=test-phonepe-salt');
        $_ENV['PHONEPE_SALT_KEY'] = 'test-phonepe-salt';
        putenv('PHONEPE_SALT_INDEX=1');
        $_ENV['PHONEPE_SALT_INDEX'] = '1';
        putenv('PHONEPE_MERCHANT_ID=TESTMERCHANT');
        $_ENV['PHONEPE_MERCHANT_ID'] = 'TESTMERCHANT';
        $this->switchOnPaymentGateways();
    }

    public function test_planted_payment_backdoor_routes_are_removed()
    {
        $this->get('/vogue-pay/callback')->assertStatus(404);
        $this->assertGuest();

        $this->get('/customer-products/admin')->assertStatus(404);
        $this->assertGuest();

        $this->get('/checkout-payment-detail')->assertStatus(404);
        $this->assertGuest();
    }

    public function test_phonepe_redirecturl_cannot_authenticate_as_admin_or_any_user()
    {
        $response = $this->get('/phonepe/redirecturl?transactionId=cart_payment-1-9&code=PAYMENT_SUCCESS');

        $response->assertRedirect(route('order_confirmed'));
        $this->assertGuest();
    }

    public function test_phonepe_callback_rejects_forged_payload_without_valid_signature()
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $originalBalance = (float) $admin->balance;

        $forgedPayload = base64_encode(json_encode([
            'code' => 'PAYMENT_SUCCESS',
            'data' => [
                'merchantId' => 'TESTMERCHANT',
                'merchantTransactionId' => 'wallet_payment-' . $admin->id . '-' . $admin->id . '-12345',
                'amount' => 500000,
            ],
        ]));

        // Missing X-VERIFY
        $this->post('/phonepe/callbackUrl', ['response' => $forgedPayload])
            ->assertStatus(401);
        $this->assertGuest();

        // Invalid X-VERIFY
        $this->withHeaders(['X-VERIFY' => 'forged###1'])
            ->post('/phonepe/callbackUrl', ['response' => $forgedPayload])
            ->assertStatus(401);

        // Forged API v2 callback
        $this->withHeaders([
            'System-Key' => 'test-system-key',
            'X-VERIFY' => 'forged###1',
        ])->postJson('/api/v2/phonepe/callbackUrl', ['response' => $forgedPayload])
            ->assertStatus(401);

        $admin->refresh();
        $this->assertSame($originalBalance, (float) $admin->balance);
    }

    public function test_phonepe_callback_accepts_valid_signature_without_creating_session()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $originalBalance = (float) $customer->balance;

        $payload = base64_encode(json_encode([
            'code' => 'PAYMENT_SUCCESS',
            'data' => [
                'merchantId' => 'TESTMERCHANT',
                'merchantTransactionId' => 'wallet_payment-' . $customer->id . '-' . $customer->id . '-99999',
                'amount' => 25000, // 250.00
            ],
        ]));
        $xVerify = hash('sha256', $payload . 'test-phonepe-salt') . '###1';

        $response = $this->withHeaders(['X-VERIFY' => $xVerify])
            ->post('/phonepe/callbackUrl', ['response' => $payload]);

        $response->assertRedirect(route('wallet.index'));

        $customer->refresh();
        $this->assertEquals($originalBalance + 250.0, (float) $customer->balance);
    }
}
