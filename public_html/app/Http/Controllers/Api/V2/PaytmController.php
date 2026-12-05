<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\CombinedOrder;
use App\Models\SellerPackage;
use App\Models\User;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use PaytmWallet;

class PaytmController extends Controller
{

    public function pay(Request $request)
    {
        $payment_type = $request->payment_type;
        $combined_order_id = $request->combined_order_id;
        $amount = $request->amount;
        $user_id = $request->user_id;
        $package_id = 0;

        if (isset($request->package_id)) {
            $package_id = $request->package_id;
        }


        $user = User::findOrFail($request->user_id);
        $verifier = app(PaymentVerificationUtility::class);
        $ctxToken = $verifier->encodeSignedContext([
            'payment_type' => $payment_type,
            'combined_order_id' => $combined_order_id,
            'user_id' => $user_id,
            'package_id' => $package_id,
        ]);

        if ($payment_type == 'cart_payment') {
            $combined_order = CombinedOrder::findOrFail($combined_order_id);
            $amount = floatval($combined_order->grand_total);
        } elseif ($payment_type == 'wallet_payment') {
            $amount = floatval($amount);
        } elseif ($payment_type == 'seller_package_payment') {
            $package = SellerPackage::findOrFail($package_id);
            $amount = floatval($package->amount);
        } else {
            return response()->json(['result' => false, 'message' => translate('Invalid payment type')], 400);
        }

        $payment = PaytmWallet::with('receive');
        $payment->prepare([
            'order' => rand(10000, 99999),
            'user' => $user->id,
            'mobile_number' => $user->phone,
            'email' => $user->email,
            'amount' => $amount,
            'callback_url' => route('api.paytm.callback', ['ctx' => $ctxToken]),
        ]);

        return $payment->receive();
    }

    public function callback(Request $request)
    {
        $verifier = app(PaymentVerificationUtility::class);
        $ctx = $verifier->decodeSignedContext($request->query('ctx'));
        if ($ctx === null) {
            return response()->json(['result' => false, 'message' => translate('Invalid or expired callback signature')], 403);
        }

        $transaction = PaytmWallet::with('receive');
        $response = $transaction->response();

        if ($transaction->isSuccessful()) {
            $txId = (string) ($response['TXNID'] ?? $response['ORDERID'] ?? '');
            $verifiedAmount = (float) ($response['TXNAMOUNT'] ?? 0);

            return $verifier->settleVerifiedApiPayment(
                'Paytm',
                'paytm:' . $txId,
                $txId,
                (string) ($ctx['payment_type'] ?? ''),
                isset($ctx['user_id']) ? (int) $ctx['user_id'] : null,
                $verifiedAmount,
                $ctx['combined_order_id'] ?? null,
                $ctx['package_id'] ?? null,
                json_encode($response)
            );
        }

        return response()->json(['result' => false, 'message' => translate("Payment failed")], 400);
    }
}
