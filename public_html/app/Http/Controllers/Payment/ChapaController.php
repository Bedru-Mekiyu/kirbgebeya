<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CheckoutController;
use App\Models\CombinedOrder;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * Chapa payment gateway (https://developer.chapa.co).
 *
 * Flow:
 *  1. pay()      - initialise a Chapa transaction and redirect the customer to Chapa.
 *  2. webhook()  - Chapa POSTs signed events here (public HTTPS URL set in the Chapa dashboard).
 *     callback() - Chapa calls callback_url after payment (unsigned; treated only as a hint).
 *  3. settle()   - the ONLY place an order becomes "paid": the transaction is re-verified
 *                  server-side with Chapa's verify API and must match the stored tx_ref,
 *                  the order total and the ETB currency. Settlement is idempotent.
 *
 * The browser return_url (order_confirmed) never marks anything as paid.
 */
class ChapaController extends Controller
{
    const CURRENCY = 'ETB';
    const API_BASE = 'https://api.chapa.co/v1';
    const TX_REF_PATTERN = '/^[A-Za-z0-9\-_.]{1,100}$/';

    public function pay(Request $request)
    {
        // Only checkout is wired to Chapa. Without this, buying a package or topping up the wallet
        // would charge whatever checkout order is still remembered in the session.
        if (Session::get('payment_type', 'cart_payment') !== 'cart_payment') {
            flash(translate('Chapa cannot be used for this payment yet. Please choose another payment method.'))->error();
            return back();
        }

        try {
            $combined_order_id = Session::get('combined_order_id');
            if (!$combined_order_id) {
                throw new \Exception('Combined order ID not found in session.');
            }

            $combined_order = CombinedOrder::findOrFail($combined_order_id);
            $user = $combined_order->user;
            if (!$user) {
                throw new \Exception('User not found for the combined order.');
            }

            if ($combined_order->orders->isNotEmpty() && $combined_order->orders->every(fn ($o) => $o->payment_status === 'paid')) {
                flash(translate('This order has already been paid.'))->info();
                return redirect()->route('purchase_history.index');
            }

            // Prices are stored in the store's default currency. Chapa is charged in ETB,
            // so refuse (rather than silently convert) if the store is not set to ETB.
            $store_currency = strtoupper((string) optional(get_system_default_currency())->code);
            if ($store_currency !== self::CURRENCY) {
                throw new \Exception("Store default currency is '{$store_currency}', but Chapa charges in " . self::CURRENCY . '. Refusing to convert.');
            }

            $amount = round((float) $combined_order->grand_total, 2);
            if ($amount <= 0) {
                throw new \Exception('Order total must be greater than zero.');
            }

            $tx_ref = 'kirbgebeya-' . $combined_order->id . '-' . Str::uuid();
            $name_parts = explode(' ', trim((string) $user->name), 2);

            $data = [
                'amount'        => number_format($amount, 2, '.', ''),
                'currency'      => self::CURRENCY,
                'email'         => $user->email,
                'first_name'    => $name_parts[0] !== '' ? $name_parts[0] : 'Customer',
                'last_name'     => isset($name_parts[1]) ? $name_parts[1] : 'User',
                'tx_ref'        => $tx_ref,
                'callback_url'  => route('chapa.callback'),
                'return_url'    => route('order_confirmed'),
                'customization' => [
                    'title'       => $this->storeTitle(),
                    'description' => $this->orderDescription($combined_order),
                ],
            ];

            // Chapa's email field is optional but strictly validated: it rejects
            // missing/invalid addresses and reserved domains (e.g. example.com).
            // Phone-only customers have no email, so only send a usable one.
            if (!$this->isChapaAcceptableEmail($user->email)) {
                unset($data['email']);
            }

            $secret_key = config('services.chapa.secret');
            if (empty($secret_key)) {
                throw new \Exception('Chapa secret key is not configured.');
            }

            $response = Http::timeout(30)
                ->withToken($secret_key)
                ->acceptJson()
                ->post(self::API_BASE . '/transaction/initialize', $data);

            if ($response->successful() && $response->json('status') === 'success' && $response->json('data.checkout_url')) {
                foreach ($combined_order->orders as $order) {
                    $details = json_decode((string) $order->payment_details, true);
                    $previous = (is_array($details) && isset($details['tx_refs']) && is_array($details['tx_refs'])) ? $details['tx_refs'] : [];
                    if (is_array($details) && !empty($details['tx_ref'])) {
                        $previous[] = $details['tx_ref'];
                    }
                    // Keep every reference ever issued for this order, so a payment made on an
                    // older checkout link can still be matched (and a second payment detected).
                    $order->tx_ref = $tx_ref;
                    $order->payment_details = json_encode([
                        'payment_method' => 'chapa',
                        'tx_ref'         => $tx_ref,
                        'tx_refs'        => array_values(array_unique(array_merge($previous, [$tx_ref]))),
                        'amount'         => $data['amount'],
                        'currency'       => self::CURRENCY,
                    ]);
                    $order->save();
                }
                return redirect($response->json('data.checkout_url'));
            }

            throw new \Exception('Chapa API request was not successful.');
        } catch (\Exception $e) {
            $logged = isset($data) ? $data : 'Data not prepared';
            if (is_array($logged)) {
                unset($logged['email']); // no customer PII in logs
            }
            Log::error('CHAPA INITIATION FAILED', [
                'exception_message'   => $e->getMessage(),
                'chapa_response_body' => isset($response) ? $response->body() : 'No Response Body',
                'data_sent_to_chapa'  => $logged,
            ]);

            flash(translate('Sorry, the payment gateway is currently unavailable. Please try again later.'))->error();
            return redirect()->route('checkout.shipping_info');
        }
    }

    /**
     * callback_url: Chapa calls this after a payment with trx_ref/ref_id/status.
     * It is NOT signed, so it is only a trigger - settle() re-verifies with Chapa.
     */
    public function callback(Request $request)
    {
        $tx_ref = $request->input('trx_ref', $request->input('tx_ref'));
        if (!$tx_ref) {
            Log::warning('CHAPA CALLBACK: no trx_ref in request.');
            return response('Callback failed.', 200);
        }

        $result = $this->settle((string) $tx_ref, 'callback');
        return response('Callback processed: ' . $result, 200);
    }

    /**
     * Webhook: Chapa POSTs JSON events here. Configure in Chapa dashboard ->
     * Settings -> Webhooks with URL https://<your-domain>/chapa/webhook and a secret hash
     * (set the same value as CHAPA_WEBHOOK_SECRET in .env).
     */
    public function webhook(Request $request)
    {
        $raw = $request->getContent();

        if (!$this->hasValidWebhookSignature($request, $raw)) {
            Log::warning('CHAPA WEBHOOK REJECTED: missing or invalid signature.', ['ip' => $request->ip()]);
            return response()->json(['message' => 'Invalid signature'], 401);
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            Log::warning('CHAPA WEBHOOK REJECTED: body is not valid JSON.');
            return response()->json(['message' => 'Invalid payload'], 400);
        }

        $event  = $payload['event'] ?? null;
        $tx_ref = $payload['tx_ref'] ?? null;

        if ($event !== 'charge.success' || !$tx_ref) {
            // Failed/cancelled/refund/payout events never mark an order paid. Acknowledge them
            // so Chapa stops retrying; they are logged for manual follow-up.
            Log::info('CHAPA WEBHOOK: event acknowledged without settlement.', [
                'event'  => $event,
                'tx_ref' => $tx_ref,
                'status' => $payload['status'] ?? null,
            ]);
            return response()->json(['message' => 'Event acknowledged'], 200);
        }

        $result = $this->settle((string) $tx_ref, 'webhook');

        if ($result === 'verify_unavailable') {
            // Chapa could not be reached to verify; a non-200 makes Chapa retry later.
            return response()->json(['message' => 'Verification temporarily unavailable', 'result' => $result], 503);
        }

        return response()->json(['message' => 'Webhook processed', 'result' => $result], 200);
    }

    /**
     * The single place where a Chapa payment marks an order as paid.
     *
     * Returns one of: paid, already_paid, invalid_reference, unknown_order, ambiguous_order,
     * verify_unavailable, verify_failed, not_successful, mismatch.
     */
    public function settle(string $tx_ref, string $source): string
    {
        $ctx = ['tx_ref' => $tx_ref, 'source' => $source];

        if (!preg_match(self::TX_REF_PATTERN, $tx_ref)) {
            Log::warning('CHAPA SETTLE: malformed tx_ref.', ['source' => $source]);
            return 'invalid_reference';
        }

        // Match the reference against what WE stored when initialising the payment -
        // never trust an order id parsed out of the reference string.
        $orders = $this->ordersForTxRef($tx_ref);
        if ($orders->isEmpty()) {
            Log::error('CHAPA SETTLE: no order has this tx_ref.', $ctx);
            return 'unknown_order';
        }
        $combined_ids = $orders->pluck('combined_order_id')->unique()->values();
        if ($combined_ids->count() !== 1) {
            Log::error('CHAPA SETTLE: tx_ref matches more than one combined order.', $ctx);
            return 'ambiguous_order';
        }
        $combined_order = CombinedOrder::find($combined_ids->first());
        if (!$combined_order) {
            Log::error('CHAPA SETTLE: combined order missing.', $ctx);
            return 'unknown_order';
        }
        $ctx['combined_order_id'] = $combined_order->id;

        // Fast idempotent exit for duplicate deliveries.
        if ($this->allPaid($combined_order->id)) {
            $this->logIfSecondPayment($combined_order->id, $tx_ref, $ctx);
            return 'already_paid';
        }

        // Server-side verification with Chapa.
        try {
            $response = Http::timeout(30)
                ->withToken((string) config('services.chapa.secret'))
                ->acceptJson()
                ->get(self::API_BASE . '/transaction/verify/' . rawurlencode($tx_ref));
        } catch (\Exception $e) {
            Log::error('CHAPA SETTLE: verify request failed.', $ctx + ['error' => $e->getMessage()]);
            return 'verify_unavailable';
        }

        if ($response->serverError()) {
            Log::error('CHAPA SETTLE: verify API server error.', $ctx + ['http' => $response->status()]);
            return 'verify_unavailable';
        }

        $data = $response->json('data');
        if (!$response->successful() || $response->json('status') !== 'success' || !is_array($data)) {
            Log::warning('CHAPA SETTLE: verification failed.', $ctx + [
                'http'    => $response->status(),
                'message' => $response->json('message'),
            ]);
            return 'verify_failed';
        }

        if (($data['status'] ?? null) !== 'success') {
            Log::info('CHAPA SETTLE: transaction not successful; order left unpaid.', $ctx + ['chapa_status' => $data['status'] ?? null]);
            return 'not_successful';
        }

        $expected_cents = (int) round(((float) $combined_order->grand_total) * 100);
        $paid_cents     = is_numeric($data['amount'] ?? null) ? (int) round(((float) $data['amount']) * 100) : null;
        $problems = [];
        if (($data['tx_ref'] ?? null) !== $tx_ref) {
            $problems[] = 'tx_ref';
        }
        if (strtoupper((string) ($data['currency'] ?? '')) !== self::CURRENCY) {
            $problems[] = 'currency';
        }
        if ($paid_cents === null || $paid_cents !== $expected_cents) {
            $problems[] = 'amount';
        }
        if ($problems) {
            Log::error('CHAPA SETTLE: verified transaction does not match the order; NOT marking paid.', $ctx + [
                'mismatch'        => $problems,
                'expected_amount' => number_format($expected_cents / 100, 2, '.', ''),
                'paid_amount'     => $data['amount'] ?? null,
                'paid_currency'   => $data['currency'] ?? null,
            ]);
            return 'mismatch';
        }

        // Atomic, idempotent settlement: lock the order rows, re-check, then mark paid once.
        return DB::transaction(function () use ($combined_order, $tx_ref, $data, $source, $ctx) {
            CombinedOrder::whereKey($combined_order->id)->lockForUpdate()->first();
            $locked = Order::where('combined_order_id', $combined_order->id)->lockForUpdate()->get();

            if ($locked->isNotEmpty() && $locked->every(fn ($o) => $o->payment_status === 'paid')) {
                $this->logIfSecondPayment($combined_order->id, $tx_ref, $ctx);
                return 'already_paid';
            }

            $first = json_decode((string) optional($locked->first())->payment_details, true);
            $tx_refs = (is_array($first) && isset($first['tx_refs']) && is_array($first['tx_refs'])) ? $first['tx_refs'] : [$tx_ref];

            (new CheckoutController)->checkout_done($combined_order->id, json_encode([
                'payment_method' => 'chapa',
                'tx_ref'         => $tx_ref,
                'tx_refs'        => $tx_refs,
                'reference'      => $data['reference'] ?? null,
                'amount'         => $data['amount'],
                'currency'       => $data['currency'],
                'method'         => $data['method'] ?? null,
                'mode'           => $data['mode'] ?? null,
                'verified_at'    => now()->toDateTimeString(),
                'verified_via'   => $source,
            ]));

            Order::where('combined_order_id', $combined_order->id)->update(['tx_ref' => $tx_ref]);

            Log::info('CHAPA SETTLE: order marked paid after server-side verification.', $ctx + ['reference' => $data['reference'] ?? null]);
            return 'paid';
        });
    }

    private function ordersForTxRef(string $tx_ref)
    {
        $direct = Order::where('payment_type', 'chapa')
            ->where('tx_ref', $tx_ref)
            ->get();
        if ($direct->isNotEmpty()) {
            return $direct->values();
        }

        if (preg_match('/^kirbgebeya-(\d+)-/', $tx_ref, $matches)) {
            $byCombined = Order::where('payment_type', 'chapa')
                ->where('combined_order_id', (int) $matches[1])
                ->get();
            $matched = $this->filterOrdersMatchingTxRef($byCombined, $tx_ref);
            if ($matched->isNotEmpty()) {
                return $matched;
            }
        }

        $legacy = Order::where('payment_type', 'chapa')
            ->where('payment_details', 'like', '%' . $tx_ref . '%')
            ->get();

        return $this->filterOrdersMatchingTxRef($legacy, $tx_ref);
    }

    private function filterOrdersMatchingTxRef($orders, string $tx_ref)
    {
        return $orders->filter(function ($order) use ($tx_ref) {
            if (($order->tx_ref ?? null) === $tx_ref) {
                return true;
            }
            $d = json_decode((string) $order->payment_details, true);
            if (!is_array($d)) {
                return false;
            }
            $refs = (isset($d['tx_refs']) && is_array($d['tx_refs'])) ? $d['tx_refs'] : [];
            return ($d['tx_ref'] ?? null) === $tx_ref || in_array($tx_ref, $refs, true);
        })->values();
    }

    private function allPaid($combined_order_id): bool
    {
        $orders = Order::where('combined_order_id', $combined_order_id)->get(['id', 'payment_status']);
        return $orders->isNotEmpty() && $orders->every(fn ($o) => $o->payment_status === 'paid');
    }

    /** The order is already paid; if this event is for a DIFFERENT tx_ref the customer paid twice. */
    private function logIfSecondPayment($combined_order_id, string $tx_ref, array $ctx): void
    {
        $order = Order::where('combined_order_id', $combined_order_id)->first();
        $d = $order ? json_decode((string) $order->payment_details, true) : null;
        $settled_ref = is_array($d) ? ($d['tx_ref'] ?? null) : null;
        if ($settled_ref && $settled_ref !== $tx_ref) {
            Log::warning('CHAPA SETTLE: order already paid with another tx_ref - possible double payment, review for refund.', $ctx + ['settled_tx_ref' => $settled_ref]);
        } else {
            Log::info('CHAPA SETTLE: duplicate notification ignored (already paid).', $ctx);
        }
    }

    private function hasValidWebhookSignature(Request $request, string $raw): bool
    {
        // Chapa signs with "your secret key". The docs are ambiguous between the dashboard
        // webhook secret hash and the API secret key, so accept either (both are private).
        $keys = array_values(array_filter([
            (string) config('services.chapa.webhook_secret'),
            (string) config('services.chapa.secret'),
        ]));
        if (empty($keys)) {
            Log::error('CHAPA WEBHOOK: no signing secret configured.');
            return false;
        }

        $x_sig = strtolower(trim((string) $request->header('x-chapa-signature')));
        $c_sig = strtolower(trim((string) $request->header('chapa-signature')));
        if ($x_sig === '' && $c_sig === '') {
            return false;
        }

        // Chapa's reference implementation HMACs JSON.stringify(body); also accept the raw body.
        $decoded = json_decode($raw, true);
        $bodies = [$raw];
        if (is_array($decoded)) {
            $bodies[] = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        foreach ($keys as $key) {
            if ($x_sig !== '') {
                foreach ($bodies as $body) {
                    if (hash_equals(hash_hmac('sha256', $body, $key), $x_sig)) {
                        return true;
                    }
                }
            }
            if ($c_sig !== '' && hash_equals(hash_hmac('sha256', $key, $key), $c_sig)) {
                return true;
            }
        }
        return false;
    }

    private function storeTitle(): string
    {
        $name = trim((string) (get_setting('site_name') ?: get_setting('website_name') ?: 'Kirb Gebeya'));
        $name = preg_replace('/[^A-Za-z0-9 \-_.]/', '', $name);
        return Str::limit($name !== '' ? $name : 'Kirb Gebeya', 50, '');
    }

    private function orderDescription(CombinedOrder $combined_order): string
    {
        // Chapa rejects some punctuation (e.g. ':'), so keep to letters, digits, space, - _ .
        $codes = $combined_order->orders->pluck('code')->filter()->map(function ($code) {
            return preg_replace('/[^A-Za-z0-9\-_.]/', '', (string) $code);
        })->filter()->values();

        $description = $codes->isNotEmpty()
            ? 'Order ' . $codes->implode(' ')
            : 'Order ' . $combined_order->id;

        return Str::limit($description, 100, '');
    }

    private function isChapaAcceptableEmail($email)
    {
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $domain = strtolower(substr(strrchr($email, '@'), 1));
        $reserved = ['example.com', 'example.org', 'example.net'];
        $reservedTlds = ['test', 'example', 'invalid', 'localhost'];
        $tld = substr(strrchr($domain, '.'), 1);
        return !in_array($domain, $reserved, true) && !in_array($tld, $reservedTlds, true);
    }
}
