<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Models\User;
use App\Utility\PaymentVerificationUtility;
use Exception;
use Rave as Flutterwave;
use Illuminate\Http\Request;


class FlutterwaveController extends Controller
{

    public function getUrl(Request $request)
    {
        $payment_type = $request->payment_type;
        $combined_order_id = $request->combined_order_id;
        $amount = $request->amount;
        $user_id = $request->user_id;
        if (isset($request->package_id)) {
            $package_id = $request->package_id;
        }


        if ($payment_type == 'cart_payment') {
            $combined_order = CombinedOrder::findOrFail($combined_order_id);
            return $this->initialize($payment_type, $combined_order_id, $combined_order->grand_total, $user_id);
        } elseif ($payment_type == 'wallet_payment') {
            return $this->initialize($payment_type, $combined_order_id, $amount, $user_id);
        } elseif ($payment_type == 'seller_package_payment') {
            $package = SellerPackage::findOrFail($package_id ?? 0);
            return $this->initialize($payment_type, $combined_order_id, $package->amount, $user_id, $package->id);
        } elseif ($payment_type == 'customer_package_payment') {
            $package = CustomerPackage::findOrFail($package_id ?? 0);
            return $this->initialize($payment_type, $combined_order_id, $package->amount, $user_id, $package->id);
        }
    }

    public function initialize($payment_type, $combined_order_id, $amount, $user_id, $package_id = 0)
    {
        $user = User::find($user_id);
        //This generates a payment reference
        $reference = Flutterwave::generateReference();

        $verifier = app(PaymentVerificationUtility::class);
        $ctxToken = $verifier->encodeSignedContext([
            'payment_type' => $payment_type,
            'combined_order_id' => $combined_order_id,
            'user_id' => $user_id,
            'package_id' => $package_id,
        ]);

        // Enter the details of the payment
        $data = [
            'payment_options' => 'card,banktransfer',
            'amount' => $amount,
            'email' => $user->email,
            'tx_ref' => $reference,
            'currency' => config('services.flutterwave.currency_code') ?: env('FLW_PAYMENT_CURRENCY_CODE'),
            'redirect_url' => route('api.flutterwave.callback', ['ctx' => $ctxToken]),
            'customer' => [
                'email' => $user->email,
                "phone_number" => $user->phone,
                "name" => $user->name
            ],

            "customizations" => [
                "title" => 'Payment',
                "description" => ""
            ]
        ];

        $payment = Flutterwave::initializePayment($data);


        if ($payment['status'] !== 'success') {
            // notify something went wrong
            return response()->json(['result' => false, 'url' => '', 'message' => "Could not find redirect url"]);
        }
        return response()->json(['result' => true, 'url' => $payment['data']['link'], 'message' => "Url generated"]);
    }



    public function callback(Request $request)
    {
        $verifier = app(PaymentVerificationUtility::class);
        $ctx = $verifier->decodeSignedContext($request->query('ctx'));
        if ($ctx === null) {
            return response()->json(['result' => false, 'message' => translate('Invalid or expired callback signature')], 403);
        }

        $status = $request->status;

        //if payment is successful
        if ($status == 'successful') {
            $transactionID = Flutterwave::getTransactionIDFromCallback();
            $data = Flutterwave::verifyTransaction($transactionID);

            try {
                $payment = $data['data'] ?? null;

                if (is_array($payment) && ($payment['status'] ?? null) === 'successful') {
                    $txId = (string) ($payment['id'] ?? $transactionID);
                    $verifiedAmount = (float) ($payment['amount'] ?? 0);

                    return $verifier->settleVerifiedApiPayment(
                        'Flutterwave',
                        'flutterwave:' . $txId,
                        $txId,
                        (string) ($ctx['payment_type'] ?? ''),
                        isset($ctx['user_id']) ? (int) $ctx['user_id'] : null,
                        $verifiedAmount,
                        $ctx['combined_order_id'] ?? null,
                        $ctx['package_id'] ?? null,
                        json_encode($payment)
                    );
                } else {
                    return response()->json(['result' => false, 'message' => translate("Payment is unsuccessful")], 400);
                }
            } catch (Exception $e) {
                return response()->json(['result' => false, 'message' => translate("Unsuccessful")], 500);
            }
        } elseif ($status == 'cancelled') {
            return response()->json(['result' => false, 'message' => translate("Payment Cancelled")]);
        }

        return response()->json(['result' => false, 'message' => translate("Payment is unsuccessful")], 400);
    }
}
