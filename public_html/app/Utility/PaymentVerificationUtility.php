<?php

namespace App\Utility;

use App\Models\BusinessSetting;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\Order;
use App\Models\SellerPackage;
use App\Models\SellerPackagePayment;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class PaymentVerificationUtility
{
    public function hasProcessedTransaction(string $txRef, ?string $paymentMethod = null): bool
    {
        if ($txRef === '') {
            return true;
        }

        if (Cache::has('api_pay_tx_' . hash('sha256', $txRef))) {
            return true;
        }

        $needle = '%' . addcslashes(json_encode($txRef), '%_\\') . '%';

        $walletQuery = Wallet::where('payment_details', 'like', $needle);
        if ($paymentMethod !== null) {
            $walletQuery->where('payment_method', $paymentMethod);
        }
        if ($walletQuery->exists()) {
            return true;
        }

        if (Order::where('payment_details', 'like', $needle)->exists()) {
            return true;
        }

        if (Schema::hasTable('seller_package_payments') && SellerPackagePayment::where('payment_details', 'like', $needle)->exists()) {
            return true;
        }

        return false;
    }

    public function markTransactionProcessed(string $txRef): void
    {
        if ($txRef !== '') {
            Cache::put('api_pay_tx_' . hash('sha256', $txRef), true, now()->addDays(7));
        }
    }

    public function claimTransaction(string $txRef): bool
    {
        if ($txRef === '' || $this->hasProcessedTransaction($txRef)) {
            return false;
        }

        return Cache::add('api_pay_tx_' . hash('sha256', $txRef), true, now()->addDays(7));
    }

    public function encodeSignedContext(array $payload, int $ttlSeconds = 7200): string
    {
        $payload['exp'] = time() + $ttlSeconds;
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $encoded = rtrim(strtr(base64_encode((string) $json), '+/', '-_'), '=');
        $secret = (string) (config('app.key') ?: env('APP_KEY', 'kirbgebeya-fallback-key'));
        $sig = hash_hmac('sha256', $encoded, $secret);

        return $encoded . '.' . $sig;
    }

    public function decodeSignedContext(?string $token): ?array
    {
        if (!is_string($token) || strpos($token, '.') === false) {
            return null;
        }

        [$encoded, $sig] = explode('.', $token, 2);
        if ($encoded === '' || $sig === '') {
            return null;
        }

        $secret = (string) (config('app.key') ?: env('APP_KEY', 'kirbgebeya-fallback-key'));
        $expected = hash_hmac('sha256', $encoded, $secret);
        if (!hash_equals($expected, $sig)) {
            return null;
        }

        $padded = strtr($encoded, '-_', '+/') . str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $decoded = json_decode((string) base64_decode($padded, true), true);
        if (!is_array($decoded) || !isset($decoded['exp']) || (int) $decoded['exp'] < time()) {
            return null;
        }

        return $decoded;
    }

    public function verifyExpectedAmount(string $paymentType, float $verifiedAmount, $combinedOrderId = null, $packageId = null): bool
    {
        if ($paymentType === 'cart_payment') {
            $combinedOrder = $combinedOrderId ? CombinedOrder::find($combinedOrderId) : null;
            return $combinedOrder !== null && $verifiedAmount + 0.01 >= (float) $combinedOrder->grand_total;
        }

        if ($paymentType === 'wallet_payment') {
            return $verifiedAmount > 0;
        }

        if ($paymentType === 'customer_package_payment') {
            $package = $packageId ? CustomerPackage::find($packageId) : null;
            return $package !== null && $verifiedAmount + 0.01 >= (float) $package->amount;
        }

        if ($paymentType === 'seller_package_payment') {
            $package = $packageId ? SellerPackage::find($packageId) : null;
            return $package !== null && $verifiedAmount + 0.01 >= (float) $package->amount;
        }

        return false;
    }

    public function claimAndVerifyWebTransaction(
        string $txKey,
        string $paymentType,
        float $verifiedAmount,
        $combinedOrderId = null,
        ?array $paymentData = null
    ): bool {
        $packageId = $paymentType === 'customer_package_payment'
            ? ($paymentData['customer_package_id'] ?? null)
            : ($paymentData['seller_package_id'] ?? null);

        if (!$this->verifyExpectedAmount($paymentType, $verifiedAmount, $combinedOrderId, $packageId)) {
            return false;
        }

        return $this->claimTransaction($txKey);
    }

    /**
     * Settle an API payment after gateway-side verification has produced authoritative
     * transaction reference, status, and paid amount.
     */
    public function settleVerifiedApiPayment(
        string $paymentMethod,
        string $txKey,
        string $rawTxId,
        string $paymentType,
        ?int $userId,
        float $verifiedAmount,
        $combinedOrderId,
        $packageId,
        string $encodedDetails
    ): JsonResponse {
        if ($txKey === '' || $this->hasProcessedTransaction($txKey) || ($rawTxId !== '' && $this->hasProcessedTransaction($rawTxId))) {
            return response()->json([
                'result' => false,
                'message' => translate('Payment already processed'),
            ], 409);
        }

        if ($paymentType === 'cart_payment') {
            $combinedOrder = $combinedOrderId ? CombinedOrder::find($combinedOrderId) : null;
            if (!$combinedOrder || $verifiedAmount + 0.01 < (float) $combinedOrder->grand_total) {
                return response()->json(['result' => false, 'message' => translate('Payment verification failed')], 400);
            }
            $this->markTransactionProcessed($txKey);
            if ($rawTxId !== '') {
                $this->markTransactionProcessed($rawTxId);
            }
            checkout_done($combinedOrder->id, $encodedDetails);
            return response()->json(['result' => true, 'message' => translate('Payment is successful')]);
        }

        $user = $userId ? User::find($userId) : null;
        if (!$user) {
            return response()->json(['result' => false, 'message' => translate('Payment verification failed')], 400);
        }

        if ($paymentType === 'wallet_payment') {
            if ($verifiedAmount <= 0) {
                return response()->json(['result' => false, 'message' => translate('Payment verification failed')], 400);
            }
            $this->markTransactionProcessed($txKey);
            if ($rawTxId !== '') {
                $this->markTransactionProcessed($rawTxId);
            }
            wallet_payment_done($user->id, $verifiedAmount, $paymentMethod, $encodedDetails);
            return response()->json(['result' => true, 'message' => translate('Payment is successful')]);
        }

        if ($paymentType === 'seller_package_payment') {
            $package = $packageId ? SellerPackage::find($packageId) : null;
            if (!$package || !$user->shop || $verifiedAmount + 0.01 < (float) $package->amount) {
                return response()->json(['result' => false, 'message' => translate('Payment verification failed')], 400);
            }
            $this->markTransactionProcessed($txKey);
            if ($rawTxId !== '') {
                $this->markTransactionProcessed($rawTxId);
            }
            seller_purchase_payment_done($user->id, $package->id, $verifiedAmount, $paymentMethod, $encodedDetails);
            return response()->json(['result' => true, 'message' => translate('Payment is successful')]);
        }

        if ($paymentType === 'customer_package_payment') {
            $package = $packageId ? CustomerPackage::find($packageId) : null;
            if (!$package || $verifiedAmount + 0.01 < (float) $package->amount) {
                return response()->json(['result' => false, 'message' => translate('Payment verification failed')], 400);
            }
            $this->markTransactionProcessed($txKey);
            if ($rawTxId !== '') {
                $this->markTransactionProcessed($rawTxId);
            }
            customer_purchase_payment_done($user->id, $package->id);
            return response()->json(['result' => true, 'message' => translate('Payment is successful')]);
        }

        return response()->json(['result' => false, 'message' => translate('Payment verification failed')], 400);
    }

    public function verifyAamarpay(string $merTxnid): ?array
    {
        $storeId = trim((string) (config('services.aamarpay.store_id') ?: env('AAMARPAY_STORE_ID', '')));
        $signatureKey = trim((string) (config('services.aamarpay.signature_key') ?: env('AAMARPAY_SIGNATURE_KEY', '')));

        if ($storeId === '' || $signatureKey === '' || $merTxnid === '') {
            return null;
        }

        $verifyUrl = (get_setting('aamarpay_sandbox') == 1)
            ? 'https://sandbox.aamarpay.com/api/v1/trxcheck/request.php'
            : 'https://secure.aamarpay.com/api/v1/trxcheck/request.php';

        try {
            $response = Http::timeout(15)->acceptJson()->get($verifyUrl, [
                'request_id' => $merTxnid,
                'store_id' => $storeId,
                'signature_key' => $signatureKey,
                'type' => 'json',
            ]);
        } catch (\Throwable $e) {
            return null;
        }

        $verified = $response->json();
        if (
            !$response->successful() ||
            !is_array($verified) ||
            ($verified['pay_status'] ?? null) !== 'Successful' ||
            (string) ($verified['mer_txnid'] ?? '') !== $merTxnid
        ) {
            return null;
        }

        return $verified;
    }

    public function verifyPaystack(string $reference): ?array
    {
        $secretKey = trim((string) (config('services.paystack.secret_key') ?: env('PAYSTACK_SECRET_KEY', '')));
        if ($secretKey === '' || $reference === '') {
            return null;
        }

        try {
            $response = Http::timeout(20)
                ->withToken($secretKey)
                ->acceptJson()
                ->get('https://api.paystack.co/transaction/verify/' . rawurlencode($reference));
        } catch (\Throwable $e) {
            return null;
        }

        $json = $response->json();
        $data = is_array($json) ? ($json['data'] ?? null) : null;
        if (
            !$response->successful() ||
            !is_array($data) ||
            ($data['status'] ?? null) !== 'success' ||
            (string) ($data['reference'] ?? '') !== $reference
        ) {
            return null;
        }

        return $data;
    }

    public function verifyRazorpay(string $paymentId): ?array
    {
        $key = trim((string) (config('services.razorpay.key') ?: env('RAZOR_KEY', '')));
        $secret = trim((string) (config('services.razorpay.secret') ?: env('RAZOR_SECRET', '')));
        if ($key === '' || $secret === '' || $paymentId === '') {
            return null;
        }

        try {
            $response = Http::timeout(20)
                ->withBasicAuth($key, $secret)
                ->acceptJson()
                ->get('https://api.razorpay.com/v1/payments/' . rawurlencode($paymentId));
        } catch (\Throwable $e) {
            return null;
        }

        $data = $response->json();
        if (
            !$response->successful() ||
            !is_array($data) ||
            ($data['status'] ?? null) !== 'captured' ||
            (string) ($data['id'] ?? '') !== $paymentId
        ) {
            return null;
        }

        return $data;
    }

    public function verifyIyzico(string $token): ?array
    {
        $apiKey = trim((string) (config('services.iyzico.api_key') ?: env('IYZICO_API_KEY', '')));
        $secretKey = trim((string) (config('services.iyzico.secret_key') ?: env('IYZICO_SECRET_KEY', '')));
        if ($apiKey === '' || $secretKey === '' || $token === '') {
            return null;
        }

        $options = new \Iyzipay\Options();
        $options->setApiKey($apiKey);
        $options->setSecretKey($secretKey);

        $sandboxSetting = BusinessSetting::where('type', 'iyzico_sandbox')->first();
        if ($sandboxSetting && (int) $sandboxSetting->value === 1) {
            $options->setBaseUrl('https://sandbox-api.iyzipay.com');
        } else {
            $options->setBaseUrl('https://api.iyzipay.com');
        }

        try {
            $iyzicoRequest = new \Iyzipay\Request\RetrievePayWithIyzicoRequest();
            $iyzicoRequest->setLocale(\Iyzipay\Model\Locale::TR);
            $iyzicoRequest->setConversationId('123456789');
            $iyzicoRequest->setToken($token);

            $payWithIyzico = \Iyzipay\Model\PayWithIyzico::retrieve($iyzicoRequest, $options);
        } catch (\Throwable $e) {
            return null;
        }

        if (
            !$payWithIyzico ||
            strtolower((string) $payWithIyzico->getStatus()) !== 'success' ||
            strtoupper((string) $payWithIyzico->getPaymentStatus()) !== 'SUCCESS'
        ) {
            return null;
        }

        return [
            'token' => (string) $payWithIyzico->getToken(),
            'paymentId' => (string) $payWithIyzico->getPaymentId(),
            'paidPrice' => (float) $payWithIyzico->getPaidPrice(),
            'raw' => $payWithIyzico->getRawResult(),
        ];
    }

    public function verifyNagad(string $verifyUrl, string $paymentRefId): ?array
    {
        if ($paymentRefId === '') {
            return null;
        }

        try {
            $response = Http::timeout(15)->acceptJson()->get($verifyUrl);
        } catch (\Throwable $e) {
            return null;
        }

        $data = $response->json();
        if (
            !$response->successful() ||
            !is_array($data) ||
            ($data['status'] ?? null) !== 'Success' ||
            (string) ($data['paymentRefId'] ?? '') !== $paymentRefId
        ) {
            return null;
        }

        return $data;
    }
}
