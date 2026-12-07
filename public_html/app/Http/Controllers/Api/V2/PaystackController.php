<?php


namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\WalletController;
use App\Models\CombinedOrder;
use App\Models\User;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use Paystack;

class PaystackController extends Controller
{

    public function init(Request $request)
    {
        $amount = $request->amount;
        if ($request->combined_order_id) {
            $combined_order = CombinedOrder::find($request->combined_order_id);
            $amount = $combined_order->grand_total;
        }
        $user_id = $request->user_id;

        $user = User::find($user_id);
        $request->email = $user->email;
        $request->amount = round($amount * 100);
        $request->currency = config('services.paystack.currency_code', 'NGN');
        $request->reference = Paystack::genTranxRef();
        return Paystack::getAuthorizationUrl()->redirectNow();
    }


    // the callback function is in the main controller of web | paystackcontroller

    public function payment_success(Request $request)
    {
        try {
            $details = json_decode((string) $request->payment_details, true);
            $reference = trim((string) (
                $request->input('reference')
                ?: $request->input('trxref')
                ?: ($details['reference'] ?? $details['data']['reference'] ?? $details['trxref'] ?? '')
            ));

            $verifier = app(PaymentVerificationUtility::class);
            $verified = $verifier->verifyPaystack($reference);
            if ($verified === null) {
                return response()->json(['result' => false, 'message' => translate("Payment verification failed")], 400);
            }

            $verifiedAmount = ((float) ($verified['amount'] ?? 0)) / 100;

            return $verifier->settleVerifiedApiPayment(
                'Paystack',
                'paystack:' . $reference,
                $reference,
                (string) $request->payment_type,
                $request->user_id ? (int) $request->user_id : null,
                $verifiedAmount,
                $request->combined_order_id,
                $request->package_id,
                json_encode($verified)
            );
        } catch (\Exception $e) {
            return response()->json(['result' => false, 'message' => translate("Payment verification failed")], 500);
        }
    }
}
