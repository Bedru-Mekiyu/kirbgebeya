<?php

namespace Tests\Feature;

use App\Models\CombinedOrder;
use App\Models\Order;
use App\Models\User;
use App\Utility\PayfastUtility;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PayfastSecurityTest extends TestCase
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
        putenv('PAYFAST_MERCHANT_ID=');
        putenv('PAYFAST_MERCHANT_KEY=');
        putenv('PAYFAST_PASSPHRASE=');
        unset($_ENV['PAYFAST_MERCHANT_ID'], $_ENV['PAYFAST_MERCHANT_KEY'], $_ENV['PAYFAST_PASSPHRASE']);
        config([
            'services.payfast.merchant_id' => null,
            'services.payfast.merchant_key' => null,
            'services.payfast.passphrase' => null,
        ]);
        parent::tearDown();
    }

    private function setPayfastCredentials(
        string $merchantId = '10000100',
        string $merchantKey = '46f0cd694581a',
        string $passphrase = 'payfast_secret_phrase'
    ): void {
        putenv('PAYFAST_MERCHANT_ID=' . $merchantId);
        $_ENV['PAYFAST_MERCHANT_ID'] = $merchantId;
        putenv('PAYFAST_MERCHANT_KEY=' . $merchantKey);
        $_ENV['PAYFAST_MERCHANT_KEY'] = $merchantKey;
        putenv('PAYFAST_PASSPHRASE=' . $passphrase);
        $_ENV['PAYFAST_PASSPHRASE'] = $passphrase;
        config([
            'services.payfast.merchant_id' => $merchantId,
            'services.payfast.merchant_key' => $merchantKey,
            'services.payfast.passphrase' => $passphrase,
        ]);
    }

    private function signItn(array $data, string $passphrase = 'payfast_secret_phrase'): array
    {
        $paramString = PayfastUtility::buildParamString($data);
        $data['signature'] = md5($paramString . '&passphrase=' . urlencode($passphrase));
        return $data;
    }

    public function test_web_payfast_notify_rejects_unverified_requests_and_never_exfiltrates_mail()
    {
        Mail::fake();

        $order = Order::where('payment_status', 'unpaid')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        $this->post('/payfast/checkout/notify', [
            'payment_status' => 'COMPLETE',
            'custom_str1' => $order->combined_order_id,
            'amount_gross' => '100.00',
        ])->assertStatus(400);

        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        $this->post('/payfast/wallet/notify', [
            'payment_status' => 'COMPLETE',
            'custom_str1' => $customer->id,
            'amount_gross' => '50000.00',
        ])->assertStatus(400);

        $customer->refresh();
        $this->assertEquals($initialBalance, (float) $customer->balance);

        Mail::assertNothingSent();
    }

    public function test_web_payfast_seller_package_return_does_not_grant_package_without_itn()
    {
        $seller = User::where('email', 'seller@example.com')->firstOrFail();
        $shop = $seller->shop;
        $initialPackageId = $shop ? $shop->seller_package_id : null;

        $this->actingAs($seller)
            ->withSession([
                'payment_type' => 'seller_package_payment',
                'payment_data' => ['seller_package_id' => 1, 'payment_method' => 'payfast'],
            ])
            ->get('/payfast/seller_package_payment/return')
            ->assertRedirect(route('seller.dashboard'));

        if ($shop) {
            $shop->refresh();
            $this->assertSame($initialPackageId, $shop->seller_package_id);
        }
    }

    public function test_web_payfast_itn_requires_valid_signature_server_confirmation_amount_and_blocks_replay()
    {
        $this->setPayfastCredentials();

        $order = Order::where('payment_status', 'unpaid')->firstOrFail();
        $combinedOrder = CombinedOrder::findOrFail($order->combined_order_id);
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        Http::fake([
            '*eng/query/validate' => Http::sequence()
                ->push('INVALID', 200)
                ->push('VALID', 200)
                ->push('VALID', 200)
                ->push('VALID', 200),
        ]);

        // 1. Server confirmation INVALID -> rejected
        $walletPayload1 = $this->signItn([
            'pf_payment_id' => 'PF_WEB_1',
            'payment_status' => 'COMPLETE',
            'amount_gross' => '150.00',
            'custom_str1' => (string) $customer->id,
            'merchant_id' => '10000100',
        ]);
        $this->post('/payfast/wallet/notify', $walletPayload1)->assertStatus(400);
        $customer->refresh();
        $this->assertEquals($initialBalance, (float) $customer->balance);

        // 2. Underpaid checkout order even with VALID server response -> rejected
        $underpaidCheckout = $this->signItn([
            'pf_payment_id' => 'PF_WEB_2',
            'payment_status' => 'COMPLETE',
            'amount_gross' => '1.00',
            'custom_str1' => (string) $combinedOrder->id,
            'merchant_id' => '10000100',
        ]);
        $this->post('/payfast/checkout/notify', $underpaidCheckout)->assertStatus(400);
        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);

        // 3. Valid signed & server-confirmed wallet ITN -> 200 and credits once; replay -> 409
        $walletPayload2 = $this->signItn([
            'pf_payment_id' => 'PF_WEB_3',
            'payment_status' => 'COMPLETE',
            'amount_gross' => '150.00',
            'custom_str1' => (string) $customer->id,
            'merchant_id' => '10000100',
        ]);
        $this->post('/payfast/wallet/notify', $walletPayload2)->assertStatus(200);
        $customer->refresh();
        $this->assertEquals($initialBalance + 150.0, (float) $customer->balance);

        $this->post('/payfast/wallet/notify', $walletPayload2)->assertStatus(409);
        $customer->refresh();
        $this->assertEquals($initialBalance + 150.0, (float) $customer->balance);
    }

    public function test_api_payfast_notify_rejects_forged_itn_and_blocks_replay()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        // 1. Unauthenticated forged API notify -> 400
        $this->postJson('/api/v2/payfast/notify', [
            'payment_status' => 'COMPLETE',
            'custom_str3' => 'wallet_payment',
            'custom_str1' => $customer->id,
            'amount_gross' => '99999.00',
        ])->assertStatus(400)
            ->assertJson(['result' => false]);

        $customer->refresh();
        $this->assertEquals($initialBalance, (float) $customer->balance);

        // 2. Valid signed & server-confirmed API wallet ITN succeeds once; replay returns 409
        $this->setPayfastCredentials();
        Http::fake([
            '*eng/query/validate' => Http::sequence()
                ->push('VALID', 200)
                ->push('VALID', 200),
        ]);

        $validApiItn = $this->signItn([
            'pf_payment_id' => 'PF_API_1',
            'payment_status' => 'COMPLETE',
            'amount_gross' => '95.00',
            'custom_str1' => (string) $customer->id,
            'custom_str2' => '',
            'custom_str3' => 'wallet_payment',
            'merchant_id' => '10000100',
        ]);

        $this->postJson('/api/v2/payfast/notify', $validApiItn)
            ->assertStatus(200)
            ->assertJson(['result' => true]);

        $customer->refresh();
        $this->assertEquals($initialBalance + 95.0, (float) $customer->balance);

        $this->postJson('/api/v2/payfast/notify', $validApiItn)
            ->assertStatus(409)
            ->assertJson(['result' => false]);

        $customer->refresh();
        $this->assertEquals($initialBalance + 95.0, (float) $customer->balance);
    }
}
