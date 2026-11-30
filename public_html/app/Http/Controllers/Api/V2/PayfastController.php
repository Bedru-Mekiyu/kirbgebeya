<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Models\User;
use App\Utility\PayfastUtility;
use Illuminate\Http\Request;

class PayfastController extends Controller
{

    public function pay(Request $request)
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
            $combined_order_id = $combined_order->id;
            $amount = $combined_order->grand_total;

            return PayfastUtility::create_checkout_form($combined_order_id, $amount, $payment_type, 'api');
        } elseif ($payment_type == 'wallet_payment') {
            $user_id = $request->user_id;
            $amount = $request->amount;
            return PayfastUtility::create_wallet_form($user_id, $amount, $payment_type, 'api');
        } elseif ($payment_type == 'customer_package_payment') {
            $customer_package = CustomerPackage::findOrFail($request->package_id);
            $user_id = $request->user_id;
            $package_id = $request->package_id;
            $amount = $customer_package->amount;

            return PayfastUtility::create_customer_package_form($user_id, $package_id, $amount, $payment_type, 'api');
        } elseif ($payment_type == 'seller_package_payment') {
            $seller_package = SellerPackage::findOrFail($request->package_id);
            $user_id = $request->user_id;
            $package_id = $request->package_id;
            $amount = $seller_package->amount;

            return PayfastUtility::create_seller_package_form($user_id, $package_id, $amount, $payment_type, 'api');
        }
    }

    // =========================================================================
    // =========================================================================
    public function payfast_notify(Request $request)
    {
        $pfData = PayfastUtility::verifyItn($request->all());
        if ($pfData === null) {
            return response()->json(['result' => false, 'url' => '', 'message' => 'Incomplete payment'], 400);
        }

        $pfPaymentId = (string) $pfData['pf_payment_id'];
        if (PayfastUtility::hasProcessedPaymentId($pfPaymentId)) {
            return response()->json(['result' => false, 'url' => '', 'message' => 'Payment already processed'], 409);
        }

        return self::payfast_success($pfData);
    }

    public static function payfast_success($response)
    {
        $payment_type = $response['custom_str3'] ?? null;
        $pfPaymentId = (string) ($response['pf_payment_id'] ?? '');

        if ($payment_type == 'cart_payment') {
            $combinedOrder = CombinedOrder::find($response['custom_str1'] ?? null);
            if (!$combinedOrder || !PayfastUtility::pfValidPaymentData($combinedOrder->grand_total, $response)) {
                return self::incomplete(400);
            }
            PayfastUtility::markPaymentIdProcessed($pfPaymentId);
            checkout_done($combinedOrder->id, json_encode($response));
            return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
        }

        $user = User::find($response['custom_str1'] ?? null);
        if (!$user) {
            return self::incomplete(400);
        }

        if ($payment_type == 'wallet_payment') {
            $amount = (float) ($response['amount_gross'] ?? 0);
            if ($amount <= 0) {
                return self::incomplete(400);
            }
            PayfastUtility::markPaymentIdProcessed($pfPaymentId);
            wallet_payment_done($user->id, $amount, 'PayFast', json_encode($response));
            return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
        }

        if ($payment_type == 'seller_package_payment') {
            $package = SellerPackage::find($response['custom_str2'] ?? null);
            if (!$package || !$user->shop || !PayfastUtility::pfValidPaymentData($package->amount, $response)) {
                return self::incomplete(400);
            }
            PayfastUtility::markPaymentIdProcessed($pfPaymentId);
            seller_purchase_payment_done($user->id, $package->id, (float) $response['amount_gross'], 'PayFast', json_encode($response));
            return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
        }

        if ($payment_type == 'customer_package_payment') {
            $package = CustomerPackage::find($response['custom_str2'] ?? null);
            if (!$package || !PayfastUtility::pfValidPaymentData($package->amount, $response)) {
                return self::incomplete(400);
            }
            PayfastUtility::markPaymentIdProcessed($pfPaymentId);
            customer_purchase_payment_done($user->id, $package->id);
            return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
        }

        return self::incomplete(400);
    }

    public static function payfast_return(Request $request)
    {
        return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
    }

    public static function payfast_cancel()
    {
        return self::incomplete();
    }

    public static function incomplete(int $status = 200)
    {
        return response()->json(['result' => false, 'url' => '', 'message' => "Incomplete payment"], $status);
    }
    // =========================================================================
    // =========================================================================


}
