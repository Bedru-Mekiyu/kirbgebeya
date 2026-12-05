<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use Redirect;

class KhaltiController extends Controller
{
    public function pay(Request $request)
    {
        if ($request->payment_type == 'cart_payment') {
            $combined_order = CombinedOrder::findOrFail($request->combined_order_id);
            $purchase_order_id = $combined_order->id . '-' . uniqid();
            $amount = $combined_order->grand_total;
        } elseif ($request->payment_type == 'wallet_payment') {
            $amount = $request->amount;
            $purchase_order_id = $request->payment_type . '-' . $amount  . '-' . uniqid();
        } elseif ($request->payment_type == 'seller_package_payment') {
            $package = SellerPackage::findOrFail($request->package_id);
            $amount = $package->amount;
            $purchase_order_id = $package->id . '-' . uniqid();
        } elseif ($request->payment_type == 'customer_package_payment') {
            $package = CustomerPackage::findOrFail($request->package_id);
            $amount = $package->amount;
            $purchase_order_id = $package->id . '-' . uniqid();
        } else {
            return response()->json(['result' => false, 'message' => translate('Invalid payment type')], 400);
        }

        $verifier = app(PaymentVerificationUtility::class);
        $ctxToken = $verifier->encodeSignedContext([
            'payment_type' => $request->payment_type,
            'combined_order_id' => $request->combined_order_id,
            'user_id' => $request->user_id,
            'package_id' => $request->package_id,
        ]);

        $return_url = route('api.khalti.success', ['ctx' => $ctxToken]);
        $args = http_build_query([
            'return_url' => $return_url,
            'website_url' => route('home'),
            'amount' => $amount * 100,
            "modes" => [
                "KHALTI",
                "EBANKING",
                "MOBILE_BANKING",
                "CONNECT_IPS",
                "SCT"
            ],
            'purchase_order_id' => $purchase_order_id,
            'purchase_order_name' => $request->payment_type,
        ]);
        if (get_setting('khalti_sandbox') == 1) {
            $url = 'https://a.khalti.com/api/v2/epayment/initiate/';
        } else {
            $url = 'https://khalti.com/api/v2/epayment/initiate/';
        }
        # Make the call using API.
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $args);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);

        $headers = ['Authorization: Key ' . (config('services.khalti.secret_key') ?: env('KHALTI_SECRET_KEY'))];
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        // Response
        $response = json_decode(curl_exec($ch), true);
        curl_close($ch);

        // return response()->json([
        //     "result" => true,
        //     "url" => $response['payment_url']
        // ]);
        return Redirect::to($response['payment_url']);
    }

    public function paymentDone(Request $request)
    {
        $verifier = app(PaymentVerificationUtility::class);
        $ctx = $verifier->decodeSignedContext($request->query('ctx'));
        if ($ctx === null) {
            return response()->json(['result' => false, 'message' => translate('Invalid or expired callback signature')], 403);
        }

        $args = http_build_query([
            'pidx' => $request->pidx,
        ]);
        if (get_setting('khalti_sandbox') == 1) {
            $url = 'https://a.khalti.com/api/v2/epayment/lookup/';
        } else {
            $url = 'https://khalti.com/api/v2/epayment/lookup/';
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $args);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);

        $headers = ['Authorization: Key ' . (config('services.khalti.secret_key') ?: env('KHALTI_SECRET_KEY'))];
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = json_decode(curl_exec($ch));
        curl_close($ch);

        if (is_object($response) && ($response->status ?? null) === 'Completed') {
            $pidx = (string) ($response->pidx ?? $request->pidx);
            $verifiedAmount = ((float) ($response->total_amount ?? 0)) / 100;

            return $verifier->settleVerifiedApiPayment(
                'khalti',
                'khalti:' . $pidx,
                $pidx,
                (string) ($ctx['payment_type'] ?? ''),
                isset($ctx['user_id']) ? (int) $ctx['user_id'] : null,
                $verifiedAmount,
                $ctx['combined_order_id'] ?? null,
                $ctx['package_id'] ?? null,
                json_encode($response)
            );
        }

        return response()->json(['result' => false, 'message' => translate("Payment is failed")], 400);
    }
}
