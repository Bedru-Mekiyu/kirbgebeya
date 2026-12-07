<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Models\User;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;

class AamarpayController extends Controller
{
    public function pay(Request $request)
    {
        $payment_type = $request->payment_type;
        $combined_order_id = $request->combined_order_id;
        $amount = round((float) $request->amount);
        $user_id = $request->user_id;
        $package_id = $request->package_id ?? 0;

        $user = User::find($user_id);
        if (!$user) {
            return response()->json(['result' => false, 'message' => translate("User not found")], 404);
        }
        if ($user->phone == null) {
            return response()->json(['result' => false, 'message' => translate("Please add phone number to your profile")]);
        }
        $email = $user->email ?: 'customer@exmaple.com';

        if (get_setting('aamarpay_sandbox') == 1) {
            $url = 'https://sandbox.aamarpay.com/request.php';
        } else {
            $url = 'https://secure.aamarpay.com/request.php';
        }

        if ($payment_type == 'cart_payment') {
            $combined_order = CombinedOrder::findOrFail($combined_order_id);
            $amount = round((float) $combined_order->grand_total);
        } elseif ($payment_type == 'customer_package_payment') {
            $package = CustomerPackage::findOrFail($package_id);
            $amount = round((float) $package->amount);
        } elseif ($payment_type == 'seller_package_payment') {
            $package = SellerPackage::findOrFail($package_id);
            $amount = round((float) $package->amount);
        }

        $fields = array(
            'store_id' => config('services.aamarpay.store_id'), //store id will be aamarpay,  contact integration@aamarpay.com for test/live id
            'amount' => $amount, //transaction amount
            'payment_type' => 'VISA', //no need to change
            'currency' => 'BDT',  //currenct will be USD/BDT
            'tran_id' => rand(1111111, 9999999), //transaction id must be unique from your end
            'cus_name' => $user->name,  //customer name
            'cus_email' => $email, //customer email address
            'cus_add1' => '',  //customer address
            'cus_add2' => '', //customer address
            'cus_city' => '',  //customer city
            'cus_state' => '',  //state
            'cus_postcode' => '', //postcode or zipcode
            'cus_country' => 'Bangladesh',  //country
            'cus_phone' => $user->phone, //customer phone number
            'cus_fax' => 'Not¬Applicable',  //fax
            'ship_name' => '', //ship name
            'ship_add1' => '',  //ship address
            'ship_add2' => '',
            'ship_city' => '',
            'ship_state' => '',
            'ship_postcode' => '',
            'ship_country' => 'Bangladesh',
            'desc' => config('app.name') . ' payment',
            'success_url' => route('api.amarpay.success'), //your success route
            'fail_url' => route('api.amarpay.cancel'), //your fail route
            'cancel_url' => route('cart'), //your cancel url
            'opt_a' => $payment_type,  //optional paramter
            'opt_b' => $combined_order_id,
            'opt_c' => $package_id,
            'opt_d' => $user_id,
            'signature_key' => config('services.aamarpay.signature_key') //signature key will provided aamarpay, contact integration@aamarpay.com for test/live signature key
        );

        $fields_string = http_build_query($fields);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_VERBOSE, true);
        curl_setopt($ch, CURLOPT_URL, $url);

        curl_setopt($ch, CURLOPT_POSTFIELDS, $fields_string);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $url_forward = str_replace('"', '', stripslashes(curl_exec($ch)));
        curl_close($ch);

        return $this->redirect_to_merchant($url_forward);
    }


    function redirect_to_merchant($url)
    {
        if (get_setting('aamarpay_sandbox') == 1) {
            $base_url = 'https://sandbox.aamarpay.com/';
        } else {
            $base_url = 'https://secure.aamarpay.com/';
        }

        $actionUrl = htmlspecialchars($base_url . $url, ENT_QUOTES, 'UTF-8');
        $html = '<!DOCTYPE html><html xmlns="http://www.w3.org/1999/xhtml"><head><script type="text/javascript">function closethisasap(){document.forms["redirectpost"].submit();}</script></head><body onLoad="closethisasap();"><form name="redirectpost" method="post" action="' . $actionUrl . '"></form></body></html>';

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function success(Request $request)
    {
        $merTxnid = trim((string) $request->input('mer_txnid', $request->input('tran_id', '')));
        $verifier = app(PaymentVerificationUtility::class);
        $verified = $verifier->verifyAamarpay($merTxnid);

        if ($verified === null) {
            return response()->json(['result' => false, 'message' => translate("Payment failed")], 400);
        }

        $paymentType = (string) ($verified['opt_a'] ?? '');
        $combinedOrderId = $verified['opt_b'] ?? null;
        $packageId = $verified['opt_c'] ?? null;
        $userId = isset($verified['opt_d']) ? (int) $verified['opt_d'] : null;
        $verifiedAmount = (float) ($verified['amount'] ?? 0);

        return $verifier->settleVerifiedApiPayment(
            'AmarPay',
            'aamarpay:' . $merTxnid,
            $merTxnid,
            $paymentType,
            $userId,
            $verifiedAmount,
            $combinedOrderId,
            $packageId,
            json_encode($verified)
        );
    }

    public function fail(Request $request)
    {
        return response()->json(['result' => false, 'message' => translate("Payment is failed")]);
    }
}
