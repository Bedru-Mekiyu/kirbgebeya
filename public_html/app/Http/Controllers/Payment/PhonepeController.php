<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\SellerPackageController;
use App\Http\Controllers\WalletController;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Models\User;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Session;


class PhonepeController extends Controller
{

    public function pay()
    {

        if (Session::has('payment_type')) {
            if (Session::get('payment_type') == 'cart_payment') {
                $combined_order = CombinedOrder::findOrFail(Session::get('combined_order_id'));
                $amount = $combined_order->grand_total;
                $merchantTransactionId = Session::get('payment_type') . '-' . $combined_order->id . '-' . auth()->id() . '-' . rand(0, 100000);
                $merchantUserId = auth()->id();
            } elseif (Session::get('payment_type') == 'wallet_payment') {
                $amount = Session::get('payment_data')['amount'];
                $merchantTransactionId = Session::get('payment_type') . '-' . auth()->id() . '-' . auth()->id() . '-' . rand(0, 100000);
                $merchantUserId = auth()->id();
            } elseif (Session::get('payment_type') == 'customer_package_payment') {
                $customer_package = CustomerPackage::findOrFail(Session::get('payment_data')['customer_package_id']);
                $amount = $customer_package->amount;
                $merchantTransactionId = Session::get('payment_type') . '-' . $customer_package->id . '-' . auth()->id() . '-' . rand(0, 100000);
                $merchantUserId = auth()->id();
            } elseif (Session::get('payment_type') == 'seller_package_payment') {
                $seller_package = SellerPackage::findOrFail(Session::get('payment_data')['seller_package_id']);
                $amount = $seller_package->amount;
                $merchantTransactionId = Session::get('payment_type') . '-' . $seller_package->id . '-' . auth()->id() . '-' . rand(0, 100000);
                $merchantUserId = auth()->id();
            }
        }

        // $merchantTransactionId = "MT7850590068188104";
        $merchantId = env('PHONEPE_MERCHANT_ID');
        $salt_key = env('PHONEPE_SALT_KEY');
        $salt_index = env('PHONEPE_SALT_INDEX');


        $base_url = (get_setting('phonepe_sandbox') == 1) ? "https://api-preprod.phonepe.com/apis/pg-sandbox/pg/v1/pay" : "https://api.phonepe.com/apis/hermes/pg/v1/pay";

        $post_field = [
            'merchantId' => $merchantId,
            'merchantTransactionId' => $merchantTransactionId,
            'merchantUserId' => $merchantUserId,
            'amount' => $amount * 100,
            'redirectUrl' => route('phonepe.redirecturl'),
            'redirectMode' => 'POST',
            'callbackUrl' =>  route('phonepe.callbackUrl'),
            'mobileNumber' =>  "9999999999",
            "paymentInstrument" => [
                "type" => "PAY_PAGE"
            ],
        ];
        // dd($post_field);
        $payload = base64_encode(json_encode($post_field));

        $hashedkey =  hash('sha256', $payload . "/pg/v1/pay" . $salt_key) . '###' . $salt_index;
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $base_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-VERIFY: ' . $hashedkey . '',
            'accept: application/json',
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, "\n{\n  \"request\": \"$payload\"\n}\n");

        $response = curl_exec($ch);
        $res = (json_decode($response));
        // dd($res);
        return Redirect::to($res->data->instrumentResponse->redirectInfo->url);
    }

    public function phonepe_redirecturl(Request $request)
    {
        $payment_type = explode("-", (string) $request->input('transactionId', ''));

        if ($request->input('code') === 'PAYMENT_SUCCESS' && isset($payment_type[0])) {
            if ($payment_type[0] === 'cart_payment') {
                return redirect()->route('order_confirmed');
            } elseif ($payment_type[0] === 'wallet_payment') {
                flash(translate('Recharge completed'))->success();
                return redirect()->route('wallet.index');
            } elseif ($payment_type[0] === 'customer_package_payment') {
                flash(translate('Package purchasing successful'))->success();
                return redirect()->route('dashboard');
            } elseif ($payment_type[0] === 'seller_package_payment') {
                flash(translate('Package purchasing successful'))->success();
                return redirect()->route('seller.dashboard');
            }
        }
        flash(translate('Payment failed'))->error();
        return redirect()->route('home');
    }

    /**
     * Verify PhonePe callback X-VERIFY signature and decode payload.
     */
    public static function verifyAndDecodeCallback(Request $request): ?object
    {
        $response = (string) $request->input('response', '');
        $xVerify = (string) $request->header('X-VERIFY', '');
        $saltKey = (string) (config('services.phonepe.salt_key') ?: env('PHONEPE_SALT_KEY', ''));
        $saltIndex = (string) (config('services.phonepe.salt_index') ?: env('PHONEPE_SALT_INDEX', ''));

        if ($response === '' || $xVerify === '' || $saltKey === '' || $saltIndex === '') {
            return null;
        }

        $expected = hash('sha256', $response . $saltKey) . '###' . $saltIndex;
        if (!hash_equals($expected, $xVerify)) {
            return null;
        }

        $decodedJson = base64_decode($response, true);
        if ($decodedJson === false) {
            return null;
        }

        $decoded = json_decode($decodedJson);
        if (!is_object($decoded) || !isset($decoded->data->merchantTransactionId)) {
            return null;
        }

        $configuredMerchant = (string) (config('services.phonepe.merchant_id') ?: env('PHONEPE_MERCHANT_ID', ''));
        if ($configuredMerchant !== '' && isset($decoded->data->merchantId) && (string) $decoded->data->merchantId !== $configuredMerchant) {
            return null;
        }

        return $decoded;
    }

    public function phonepe_callbackUrl(Request $request)
    {
        $decodded_response = self::verifyAndDecodeCallback($request);
        if ($decodded_response === null) {
            return response()->json(['result' => false, 'message' => 'Invalid signature or payload'], 401);
        }

        $merchantTxId = (string) $decodded_response->data->merchantTransactionId;
        $payment_type = explode("-", $merchantTxId);
        if (count($payment_type) < 3) {
            return response()->json(['result' => false, 'message' => 'Invalid transaction reference'], 400);
        }

        if (($decodded_response->code ?? null) === 'PAYMENT_SUCCESS') {
            $verifiedAmount = ((float) ($decodded_response->data->amount ?? 0)) / 100;
            $type = (string) $payment_type[0];
            $refId = $payment_type[1];
            $packageData = [
                'customer_package_id' => $type === 'customer_package_payment' ? $refId : null,
                'seller_package_id' => $type === 'seller_package_payment' ? $refId : null,
                'payment_method' => 'phonepe',
                'amount' => $verifiedAmount,
            ];

            if (!app(PaymentVerificationUtility::class)->claimAndVerifyWebTransaction(
                'web_phonepe:' . $merchantTxId,
                $type,
                $verifiedAmount,
                $type === 'cart_payment' ? $refId : null,
                $packageData
            )) {
                return response()->json(['result' => false, 'message' => 'Payment already processed or amount mismatch'], 409);
            }

            $userId = (int) $payment_type[2];
            if ($userId > 0) {
                auth()->onceUsingId($userId);
            }

            if ($type === 'cart_payment') {
                return (new CheckoutController)->checkout_done($refId, json_encode($decodded_response->data));
            } elseif ($type === 'wallet_payment') {
                return (new WalletController)->wallet_payment_done($packageData, json_encode($decodded_response->data));
            } elseif ($type === 'customer_package_payment') {
                return (new CustomerPackageController)->purchase_payment_done($packageData, json_encode($decodded_response->data));
            } elseif ($type === 'seller_package_payment') {
                return (new SellerPackageController)->purchase_payment_done($packageData, json_encode($decodded_response->data));
            }
        }

        return response()->json(['result' => false, 'message' => 'Payment not successful'], 200);
    }
}
