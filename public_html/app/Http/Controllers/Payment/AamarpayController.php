<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Models\CombinedOrder;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\SellerPackageController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\CheckoutController;
use App\Utility\PaymentVerificationUtility;
use Session;
use Auth;

class AamarpayController extends Controller
{
    public function pay()
    {
        if (Auth::user()->phone == null) {
            flash(translate('Please add phone number to your profile'))->warning();
            return redirect()->route('profile');
        }

        if (Auth::user()->email == null) {
            $email = 'customer@exmaple.com';
        } else {
            $email = Auth::user()->email;
        }

        if (get_setting('aamarpay_sandbox') == 1) {
            $url = 'https://sandbox.aamarpay.com/request.php'; // live url https://secure.aamarpay.com/request.php
        } else {
            $url = 'https://secure.aamarpay.com/request.php';
        }

        $amount = 0;
        if (Session::has('payment_type')) {
            if (Session::get('payment_type') == 'cart_payment') {
                $combined_order = CombinedOrder::findOrFail(Session::get('combined_order_id'));
                $amount = round($combined_order->grand_total);
            } elseif (Session::get('payment_type') == 'wallet_payment') {
                $amount = round(Session::get('payment_data')['amount']);
            } elseif (Session::get('payment_type') == 'customer_package_payment') {
                $customer_package = CustomerPackage::findOrFail(Session::get('payment_data')['customer_package_id']);
                $amount = round($customer_package->amount);
            } elseif (Session::get('payment_type') == 'seller_package_payment') {
                $seller_package = SellerPackage::findOrFail(Session::get('payment_data')['seller_package_id']);
                $amount = round($seller_package->amount);
            }
        }

        $fields = array(
            'store_id' => env('AAMARPAY_STORE_ID'), //store id will be aamarpay,  contact integration@aamarpay.com for test/live id
            'amount' => $amount, //transaction amount
            'payment_type' => 'VISA', //no need to change
            'currency' => 'BDT',  //currenct will be USD/BDT
            'tran_id' => rand(1111111, 9999999), //transaction id must be unique from your end
            'cus_name' => Auth::user()->name,  //customer name
            'cus_email' => $email, //customer email address
            'cus_add1' => '',  //customer address
            'cus_add2' => '', //customer address
            'cus_city' => '',  //customer city
            'cus_state' => '',  //state
            'cus_postcode' => '', //postcode or zipcode
            'cus_country' => 'Bangladesh',  //country
            'cus_phone' => Auth::user()->phone, //customer phone number
            'cus_fax' => 'Not¬Applicable',  //fax
            'ship_name' => '', //ship name
            'ship_add1' => '',  //ship address
            'ship_add2' => '',
            'ship_city' => '',
            'ship_state' => '',
            'ship_postcode' => '',
            'ship_country' => 'Bangladesh',
            'desc' => env('APP_NAME') . ' payment',
            'success_url' => route('aamarpay.success'), //your success route
            'fail_url' => route('aamarpay.fail'), //your fail route
            'cancel_url' => route('cart'), //your cancel url
            'opt_a' => Session::get('payment_type'),  //optional paramter
            'opt_b' => Session::get('combined_order_id'),
            'opt_c' => json_encode(Session::get('payment_data')),
            'opt_d' => '',
            'signature_key' => env('AAMARPAY_SIGNATURE_KEY') //signature key will provided aamarpay, contact integration@aamarpay.com for test/live signature key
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
        $storeId = (string) (config('services.aamarpay.store_id') ?: env('AAMARPAY_STORE_ID', ''));
        $signatureKey = (string) (config('services.aamarpay.signature_key') ?: env('AAMARPAY_SIGNATURE_KEY', ''));
        $merTxnid = trim((string) $request->input('mer_txnid', $request->input('tran_id', '')));

        if ($storeId === '' || $signatureKey === '' || $merTxnid === '') {
            flash(translate('Payment verification failed'))->error();
            return redirect()->route('home');
        }

        $verifier = app(PaymentVerificationUtility::class);
        if ($verifier->hasProcessedTransaction('web_aamarpay:' . $merTxnid)) {
            flash(translate('Payment already processed'))->warning();
            return redirect()->route('home');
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
            flash(translate('Payment verification unavailable'))->error();
            return redirect()->route('home');
        }

        $verified = $response->json();
        if (
            !$response->successful() ||
            !is_array($verified) ||
            ($verified['pay_status'] ?? null) !== 'Successful' ||
            (string) ($verified['mer_txnid'] ?? '') !== $merTxnid
        ) {
            flash(translate('Payment failed'))->error();
            return redirect()->route('home');
        }

        $payment_type = (string) ($verified['opt_a'] ?? $request->opt_a);
        $combined_order_id = $verified['opt_b'] ?? $request->opt_b;
        $payment_data = json_decode((string) ($verified['opt_c'] ?? $request->opt_c), true);
        $verifiedAmount = round((float) ($verified['amount'] ?? 0), 2);

        if (!$verifier->claimAndVerifyWebTransaction(
            'web_aamarpay:' . $merTxnid,
            $payment_type,
            $verifiedAmount,
            $combined_order_id,
            is_array($payment_data) ? $payment_data : null
        )) {
            flash(translate('Payment verification failed'))->error();
            return redirect()->route('home');
        }

        if ($payment_type == 'cart_payment' && $combined_order_id) {
            return (new CheckoutController)->checkout_done($combined_order_id, json_encode($verified));
        }

        if ($payment_type == 'wallet_payment' && Auth::check() && is_array($payment_data)) {
            $payment_data['amount'] = $verifiedAmount;
            return (new WalletController)->wallet_payment_done($payment_data, json_encode($verified));
        }

        if ($payment_type == 'customer_package_payment' && Auth::check() && is_array($payment_data)) {
            return (new CustomerPackageController)->purchase_payment_done($payment_data, json_encode($verified));
        }

        if ($payment_type == 'seller_package_payment' && Auth::check() && is_array($payment_data)) {
            return (new SellerPackageController)->purchase_payment_done($payment_data, json_encode($verified));
        }

        flash(translate('Payment failed'))->error();
        return redirect()->route('home');
    }

    public function fail(Request $request)
    {
        flash(translate('Payment failed'))->error();
        return redirect()->route('cart');
    }
}
