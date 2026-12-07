<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use App\Models\CombinedOrder;
use App\Models\Currency;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Chapa integration tests. Every Chapa API call is faked (Http::fake) and fake keys are
 * used, so no real credentials are needed and nothing is charged. All DB changes are
 * rolled back after each test (DatabaseTransactions).
 */
class ChapaPaymentTest extends TestCase
{
    use DatabaseTransactions;

    const WEBHOOK_SECRET = 'test-webhook-secret-hash';
    const API_SECRET = 'CHASECK_TEST-fake-key-for-tests';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.chapa.secret' => self::API_SECRET,
            'services.chapa.webhook_secret' => self::WEBHOOK_SECRET,
        ]);
        Cache::flush();
        Http::preventStrayRequests();
        $this->customer = User::where('email', 'customer@example.com')->firstOrFail();
    }

    // ---------------------------------------------------------------- helpers

    private function makeOrder(float $total = 10.00, array $txRefs = null): array
    {
        $combined = new CombinedOrder();
        $combined->user_id = $this->customer->id;
        $combined->grand_total = $total;
        $combined->save();

        $txRef = 'kirbgebeya-' . $combined->id . '-' . Str::uuid();
        $txRefs = $txRefs ?? [$txRef];

        $templateOrder = Order::where('payment_type', 'chapa')->first() ?? Order::firstOrFail();
        $order = $templateOrder->replicate();
        $order->combined_order_id = $combined->id;
        $order->user_id = $this->customer->id;
        $order->code = 'TEST-' . $combined->id;
        $order->grand_total = $total;
        $order->payment_type = 'chapa';
        $order->payment_status = 'unpaid';
        $order->payment_details = json_encode([
            'payment_method' => 'chapa',
            'tx_ref' => end($txRefs),
            'tx_refs' => $txRefs,
        ]);
        $order->save();

        return [$combined, $order, end($txRefs)];
    }

    private function verifyResponse(string $txRef, array $overrides = [], int $http = 200)
    {
        return Http::response([
            'message' => 'Payment details fetched successfully',
            'status' => 'success',
            'data' => array_merge([
                'currency' => 'ETB',
                'amount' => 10,
                'mode' => 'test',
                'method' => 'telebirr',
                'status' => 'success',
                'reference' => 'APtestRef123',
                'tx_ref' => $txRef,
            ], $overrides),
        ], $http);
    }

    private function postWebhook(array $payload, ?string $signature = 'auto', string $header = 'x-chapa-signature')
    {
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($signature === 'auto') {
            $signature = hash_hmac('sha256', $raw, self::WEBHOOK_SECRET);
        }
        if ($signature !== null) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $header))] = $signature;
        }
        return $this->call('POST', '/chapa/webhook', [], [], [], $server, $raw);
    }

    private function successEvent(string $txRef, array $overrides = []): array
    {
        return array_merge([
            'event' => 'charge.success',
            'status' => 'success',
            'currency' => 'ETB',
            'amount' => '10.00',
            'tx_ref' => $txRef,
            'reference' => 'APtestRef123',
        ], $overrides);
    }

    private function status(Order $order): string
    {
        return Order::find($order->id)->payment_status;
    }

    private function verifyCalls(): int
    {
        return count(Http::recorded(fn ($request) => Str::contains($request->url(), '/transaction/verify/')));
    }

    // ---------------------------------------------------------------- currency + checkout details

    public function test_store_default_currency_is_etb_and_prices_are_not_converted()
    {
        $default = Currency::findOrFail(get_setting('system_default_currency'));
        $this->assertSame('ETB', $default->code);
        $this->assertEquals(1.0, (float) $default->exchange_rate);
        $this->assertGreaterThan(0, Currency::where('status', 1)->where('code', 'USD')->count(), 'USD should also be active in the storefront currency switcher');
        $this->assertSame('ETB 10.00', format_price(convert_price(10)), 'A 10.00 price must stay 10.00 (no conversion)');
        $this->assertSame('ETB 187,200.00', format_price(convert_price(187200)));
    }

    public function test_pay_sends_etb_amount_store_name_and_order_number_to_chapa()
    {
        [$combined, $order] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/initialize' => Http::response([
            'status' => 'success', 'data' => ['checkout_url' => 'https://checkout.chapa.co/checkout/payment/TESTURL'],
        ])]);

        $response = $this->actingAs($this->customer)
            ->withSession(['combined_order_id' => $combined->id])
            ->post('/pay-with-chapa');

        $response->assertRedirect('https://checkout.chapa.co/checkout/payment/TESTURL');
        Http::assertSent(function ($request) use ($order) {
            $d = $request->data();
            return $request->url() === 'https://api.chapa.co/v1/transaction/initialize'
                && $request->hasHeader('Authorization', 'Bearer ' . self::API_SECRET)
                && $d['amount'] === '10.00'
                && $d['currency'] === 'ETB'
                && $d['customization']['title'] === 'Kirb Gebeya'
                && $d['customization']['description'] === 'Order ' . $order->code
                && !array_key_exists('email', $d); // example.com address is omitted
        });

        $updated = Order::find($order->id);
        $details = json_decode($updated->payment_details, true);
        $this->assertStringStartsWith('kirbgebeya-' . $combined->id . '-', $details['tx_ref']);
        $this->assertSame($details['tx_ref'], $updated->tx_ref, 'Indexed tx_ref column must be populated');
        $this->assertSame('unpaid', $this->status($order), 'Starting a payment must not mark the order paid');
    }

    public function test_pay_refuses_when_store_currency_is_not_etb()
    {
        [$combined, $order] = $this->makeOrder(10.00);
        BusinessSetting::where('type', 'system_default_currency')->update(['value' => Currency::where('code', 'USD')->value('id')]);
        Cache::flush();
        Http::fake();

        $this->actingAs($this->customer)
            ->withSession(['combined_order_id' => $combined->id])
            ->post('/pay-with-chapa')
            ->assertRedirect(route('checkout.shipping_info'));

        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- successful payment

    public function test_signed_webhook_with_verified_success_marks_order_paid()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($txRef)]);

        $this->postWebhook($this->successEvent($txRef))
            ->assertOk()->assertJson(['result' => 'paid']);

        $this->assertSame('paid', $this->status($order));
        $details = json_decode(Order::find($order->id)->payment_details, true);
        $this->assertSame('APtestRef123', $details['reference']);
        $this->assertSame('webhook', $details['verified_via']);
        $this->assertSame(1, $this->verifyCalls(), 'Must verify server-side before marking paid');
    }

    public function test_legacy_chapa_signature_header_is_accepted()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($txRef)]);

        $this->postWebhook($this->successEvent($txRef), hash_hmac('sha256', self::WEBHOOK_SECRET, self::WEBHOOK_SECRET), 'chapa-signature')
            ->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame('paid', $this->status($order));
    }

    public function test_payment_on_older_checkout_link_still_matches_order()
    {
        [$combined] = $this->makeOrder(10.00, ['kirbgebeya-old-111', 'kirbgebeya-new-222']);
        $order = Order::where('combined_order_id', $combined->id)->first();
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse('kirbgebeya-old-111')]);

        $this->postWebhook($this->successEvent('kirbgebeya-old-111'))->assertOk()->assertJson(['result' => 'paid']);
        $this->assertSame('paid', $this->status($order));
    }

    public function test_unsigned_callback_marks_paid_only_after_server_verification()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($txRef)]);

        $this->get('/chapa/callback?trx_ref=' . $txRef . '&status=success')->assertOk();
        $this->assertSame('paid', $this->status($order));
        $this->assertSame(1, $this->verifyCalls());
    }

    // ---------------------------------------------------------------- failed payments

    public function test_failed_payment_event_does_not_mark_paid()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake();

        $this->postWebhook($this->successEvent($txRef, ['event' => 'charge.failed/cancelled', 'status' => 'failed']))
            ->assertOk();
        $this->assertSame('unpaid', $this->status($order));
        Http::assertNothingSent();
    }

    public function test_success_event_but_chapa_reports_failed_does_not_mark_paid()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($txRef, ['status' => 'failed'])]);

        $this->postWebhook($this->successEvent($txRef))->assertOk()->assertJson(['result' => 'not_successful']);
        $this->assertSame('unpaid', $this->status($order));
    }

    public function test_callback_claiming_success_for_pending_transaction_does_not_mark_paid()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($txRef, ['status' => 'pending'])]);

        $this->get('/chapa/callback?trx_ref=' . $txRef . '&status=success')->assertOk();
        $this->assertSame('unpaid', $this->status($order));
    }

    public function test_browser_return_url_never_marks_paid()
    {
        [$combined, $order] = $this->makeOrder(10.00);
        Http::fake();

        $this->actingAs($this->customer)
            ->withSession(['combined_order_id' => $combined->id])
            ->get(route('order_confirmed'));

        $this->assertSame('unpaid', $this->status($order));
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- duplicates / idempotency

    public function test_duplicate_webhook_delivery_is_idempotent()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($txRef)]);

        $this->postWebhook($this->successEvent($txRef))->assertOk()->assertJson(['result' => 'paid']);
        $paidDetails = Order::find($order->id)->payment_details;

        $this->postWebhook($this->successEvent($txRef))->assertOk()->assertJson(['result' => 'already_paid']);
        $this->get('/chapa/callback?trx_ref=' . $txRef)->assertOk();

        $this->assertSame('paid', $this->status($order));
        $this->assertSame($paidDetails, Order::find($order->id)->payment_details, 'Second delivery must not change the order');
        $this->assertSame(1, $this->verifyCalls(), 'Duplicates exit before calling Chapa again');
    }

    // ---------------------------------------------------------------- invalid signatures

    public function test_invalid_webhook_signature_is_rejected()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake();

        $this->postWebhook($this->successEvent($txRef), hash_hmac('sha256', 'tampered', self::WEBHOOK_SECRET))->assertStatus(401);
        $this->postWebhook($this->successEvent($txRef), null)->assertStatus(401); // missing header

        // Body changed after signing
        $raw = json_encode($this->successEvent($txRef), JSON_UNESCAPED_SLASHES);
        $sig = hash_hmac('sha256', $raw, self::WEBHOOK_SECRET);
        $this->call('POST', '/chapa/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CHAPA_SIGNATURE' => $sig],
            str_replace('"10.00"', '"1.00"', $raw))->assertStatus(401);

        $this->assertSame('unpaid', $this->status($order));
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- verification failures / mismatches

    public function test_verify_api_rejection_does_not_mark_paid()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => Http::response(['message' => 'Invalid transaction reference', 'status' => 'failed', 'data' => null], 400)]);

        $this->postWebhook($this->successEvent($txRef))->assertOk()->assertJson(['result' => 'verify_failed']);
        $this->assertSame('unpaid', $this->status($order));
    }

    public function test_verify_api_outage_returns_503_so_chapa_retries()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => Http::response('upstream error', 502)]);

        $this->postWebhook($this->successEvent($txRef))->assertStatus(503);
        $this->assertSame('unpaid', $this->status($order));
    }

    public function test_amount_mismatch_does_not_mark_paid()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($txRef, ['amount' => 1])]);

        $this->postWebhook($this->successEvent($txRef))->assertOk()->assertJson(['result' => 'mismatch']);
        $this->assertSame('unpaid', $this->status($order));
    }

    public function test_currency_mismatch_does_not_mark_paid()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($txRef, ['currency' => 'USD'])]);

        $this->postWebhook($this->successEvent($txRef))->assertOk()->assertJson(['result' => 'mismatch']);
        $this->assertSame('unpaid', $this->status($order));
    }

    public function test_tx_ref_mismatch_in_verify_response_does_not_mark_paid()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse('kirbgebeya-someone-else')]);

        $this->postWebhook($this->successEvent($txRef))->assertOk()->assertJson(['result' => 'mismatch']);
        $this->assertSame('unpaid', $this->status($order));
    }

    public function test_forged_reference_cannot_pay_another_customers_order()
    {
        // Old code parsed the order id out of the reference. A successful payment under a
        // reference the shop never issued must not mark order N as paid.
        [$combined, $order] = $this->makeOrder(10.00);
        $forged = 'kirbgebeya-' . $combined->id . '-attacker-own-payment';
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($forged)]);

        $this->get('/chapa/callback?trx_ref=' . $forged)->assertOk();
        $this->assertSame('unpaid', $this->status($order));
        $this->assertSame(0, $this->verifyCalls());
    }

    public function test_malformed_reference_is_rejected_without_calling_chapa()
    {
        Http::fake();
        $this->get('/chapa/callback?trx_ref=' . urlencode('../../banks'))->assertOk();
        Http::assertNothingSent();
    }

    public function test_callback_settles_legacy_order_with_null_tx_ref_column_and_backfills_it()
    {
        [, $order, $txRef] = $this->makeOrder(10.00);
        // Simulate pre-migration row where tx_ref column is still null
        Order::where('id', $order->id)->update(['tx_ref' => null]);
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->verifyResponse($txRef)]);

        $this->get('/chapa/callback?trx_ref=' . $txRef)->assertOk();
        $settled = Order::find($order->id);
        $this->assertSame('paid', $settled->payment_status);
        $this->assertSame($txRef, $settled->tx_ref);
    }
}
