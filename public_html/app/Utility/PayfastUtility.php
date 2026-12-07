<?php

namespace App\Utility;

use App\Models\Order;
use App\Models\SellerPackagePayment;
use App\Models\Wallet;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class PayfastUtility
{
    public static function is_sandbox()
    {
        return get_setting('payfast_sandbox') == 1;
    }

    // 'sandbox' or 'live' | default live
    public static function action_url($mode = 'sandbox')
    {
        return $mode == 'sandbox' ? 'https://sandbox.payfast.co.za/eng/process' : 'https://www.payfast.co.za/eng/process';
    }

    // 'sandbox' or 'live' | default live
    public static function get_action_url()
    {
        return PayfastUtility::is_sandbox() ? PayfastUtility::action_url('sandbox') : PayfastUtility::action_url('live');
    }

    private static function buildForm(
        string $returnRoute,
        string $cancelRoute,
        string $notifyRoute,
        float $amount,
        string $itemName,
        string $customStr1 = '',
        string $customStr2 = '',
        string $customStr3 = ''
    ) {
        $data = [
            'merchant_id' => config('services.payfast.merchant_id'),
            'merchant_key' => config('services.payfast.merchant_key'),
            'return_url' => route($returnRoute),
            'cancel_url' => route($cancelRoute),
            'notify_url' => route($notifyRoute),
            'amount' => number_format((float) sprintf('%.2f', $amount), 2, '.', ''),
            'item_name' => $itemName,
            'custom_str1' => $customStr1,
            'custom_str2' => $customStr2,
            'custom_str3' => $customStr3,
            'custom_str4' => '',
            'custom_str5' => '',
        ];

        $passPhrase = config('services.payfast.passphrase') ?: null;
        $data['signature'] = PayfastUtility::getSignature($data, $passPhrase);

        return view('frontend.payfast.form', $data);
    }

    public static function create_checkout_form($order_id, $amount, $payment_type = '', $call_from = 'web')
    {
        $isApi = $call_from === 'api';
        return self::buildForm(
            $isApi ? 'api.payfast.return' : 'payfast.checkout.return',
            $isApi ? 'api.payfast.cancel' : 'payfast.checkout.cancel',
            $isApi ? 'api.payfast.notify' : 'payfast.checkout.notify',
            (float) $amount,
            translate("Checkout Payment"),
            (string) $order_id,
            '',
            $isApi ? (string) $payment_type : ''
        );
    }

    public static function create_wallet_form($user_id, $amount, $payment_type = '', $call_from = 'web')
    {
        $isApi = $call_from === 'api';
        return self::buildForm(
            $isApi ? 'api.payfast.return' : 'payfast.wallet.return',
            $isApi ? 'api.payfast.cancel' : 'payfast.wallet.cancel',
            $isApi ? 'api.payfast.notify' : 'payfast.wallet.notify',
            (float) $amount,
            translate("Wallet Recharge Payment"),
            (string) $user_id,
            '',
            $isApi ? (string) $payment_type : ''
        );
    }

    public static function create_customer_package_form($user_id, $package_id, $amount, $payment_type = '', $call_from = 'web')
    {
        $isApi = $call_from === 'api';
        return self::buildForm(
            $isApi ? 'api.payfast.return' : 'payfast.customer_package_payment.return',
            $isApi ? 'api.payfast.cancel' : 'payfast.customer_package_payment.cancel',
            $isApi ? 'api.payfast.notify' : 'payfast.customer_package_payment.notify',
            (float) $amount,
            translate("Customer Package Payment"),
            (string) $user_id,
            (string) $package_id,
            $isApi ? (string) $payment_type : ''
        );
    }

    public static function create_seller_package_form($user_id, $package_id, $amount, $payment_type = '', $call_from = 'web')
    {
        $isApi = $call_from === 'api';
        return self::buildForm(
            $isApi ? 'api.payfast.return' : 'payfast.seller_package_payment.return',
            $isApi ? 'api.payfast.cancel' : 'payfast.seller_package_payment.cancel',
            $isApi ? 'api.payfast.notify' : 'payfast.seller_package_payment.notify',
            (float) $amount,
            translate("Seller Package Payment"),
            (string) $user_id,
            (string) $package_id,
            $isApi ? (string) $payment_type : ''
        );
    }


    public static function getSignature($data, $passPhrase = null)
    {
        // Create parameter string
        $pfOutput = '';
        foreach( $data as $key => $val ) {
            if(!empty($val)) {
                $pfOutput .= $key .'='. urlencode( trim( $val ) ) .'&';
            }
        }
        // Remove last ampersand
        $getString = substr( $pfOutput, 0, -1 );
        if( $passPhrase !== null ) {
            $getString .= '&passphrase='. urlencode( trim( $passPhrase ) );
        }
        return md5( $getString );
    }

    public static function pfValidSignature($pfData, $pfParamString, $pfPassphrase = null)
    {
        if (!is_array($pfData) || empty($pfData['signature']) || !is_string($pfData['signature'])) {
            return false;
        }

        if ($pfPassphrase === null) {
            $envPassphrase = config('services.payfast.passphrase');
            $pfPassphrase = ($envPassphrase !== null && $envPassphrase !== '') ? (string) $envPassphrase : null;
        }

        $tempParamString = $pfPassphrase === null
            ? $pfParamString
            : $pfParamString . '&passphrase=' . urlencode(trim((string) $pfPassphrase));

        $signature = md5($tempParamString);
        return hash_equals(strtolower($signature), strtolower($pfData['signature']));
    }

    public static function pfValidIP()
    {
        $validHosts = [
            'www.payfast.co.za',
            'sandbox.payfast.co.za',
            'w1w.payfast.co.za',
            'w2w.payfast.co.za',
        ];

        $validIps = [];
        foreach ($validHosts as $pfHostname) {
            $ips = gethostbynamel($pfHostname);
            if ($ips !== false) {
                $validIps = array_merge($validIps, $ips);
            }
        }

        $clientIp = request() ? request()->ip() : ($_SERVER['REMOTE_ADDR'] ?? '');
        return $clientIp !== '' && in_array($clientIp, array_unique($validIps), true);
    }

    public static function pfValidPaymentData($cartTotal, $pfData)
    {
        if (!isset($pfData['amount_gross']) || !is_numeric($pfData['amount_gross'])) {
            return false;
        }

        return abs((float) $cartTotal - (float) $pfData['amount_gross']) <= 0.01;
    }

    public static function pfValidServerConfirmation($pfParamString, $pfHost = null, $pfProxy = null)
    {
        if ($pfParamString === '') {
            return false;
        }

        $pfHost = self::is_sandbox() ? 'sandbox.payfast.co.za' : 'www.payfast.co.za';
        $url = 'https://' . $pfHost . '/eng/query/validate';

        try {
            $response = Http::timeout(20)
                ->withBody($pfParamString, 'application/x-www-form-urlencoded')
                ->post($url);

            return $response->successful() && trim($response->body()) === 'VALID';
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function buildParamString(array $pfData): string
    {
        $parts = [];
        foreach ($pfData as $key => $val) {
            if ($key === 'signature' || is_array($val) || is_object($val)) {
                continue;
            }
            $parts[] = $key . '=' . urlencode(stripslashes((string) $val));
        }

        return implode('&', $parts);
    }

    public static function verifyItn(array $pfData): ?array
    {
        $merchantId = trim((string) config('services.payfast.merchant_id', ''));
        $merchantKey = trim((string) config('services.payfast.merchant_key', ''));

        if ($merchantId === '' || $merchantKey === '') {
            return null;
        }

        if (($pfData['payment_status'] ?? null) !== 'COMPLETE') {
            return null;
        }

        $incomingMerchantId = trim((string) ($pfData['merchant_id'] ?? ''));
        if ($incomingMerchantId === '' || !hash_equals($merchantId, $incomingMerchantId)) {
            return null;
        }

        $pfPaymentId = trim((string) ($pfData['pf_payment_id'] ?? ''));
        if ($pfPaymentId === '') {
            return null;
        }

        $pfParamString = self::buildParamString($pfData);
        if ($pfParamString === '') {
            return null;
        }

        if (!self::pfValidSignature($pfData, $pfParamString)) {
            return null;
        }

        if (!self::pfValidServerConfirmation($pfParamString)) {
            return null;
        }

        return $pfData;
    }

    public static function hasProcessedPaymentId(string $pfPaymentId): bool
    {
        if ($pfPaymentId === '') {
            return true;
        }

        if (Cache::has('payfast_pf_' . hash('sha256', $pfPaymentId))) {
            return true;
        }

        $needle = '%' . addcslashes(json_encode($pfPaymentId), '%_\\') . '%';

        if (Wallet::where('payment_method', 'like', '%payfast%')->where('payment_details', 'like', $needle)->exists()) {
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

    public static function markPaymentIdProcessed(string $pfPaymentId): void
    {
        if ($pfPaymentId !== '') {
            Cache::put('payfast_pf_' . hash('sha256', $pfPaymentId), true, now()->addDays(7));
        }
    }

    public static function check($pfData)
    {
        return self::verifyItn(is_array($pfData) ? $pfData : []) !== null;
    }
}
