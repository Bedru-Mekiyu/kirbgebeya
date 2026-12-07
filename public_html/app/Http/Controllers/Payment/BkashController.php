<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Models\CombinedOrder;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\SellerPackageController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\CheckoutController;
use App\Utility\PaymentVerificationUtility;
use Session;

class BkashController extends Controller
{
    private ?string $base_url = null;

    private function baseUrl(): string
    {
        if ($this->base_url === null) {
            $this->base_url = get_setting('bkash_sandbox', 1)
                ? "https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/"
                : "https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/";
        }
        return $this->base_url;
    }

    public function pay()
    {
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

        Session::forget('bkash_token');
        Session::put('bkash_token', $this->getToken());
        Session::put('amount', $amount);
        return redirect()->route('bkash.create_payment');
    }

    public function create_payment()
    {

        $requestbody = array(
            'mode' => '0011',
            'payerReference' => ' ',
            'callbackURL' => route('bkash.callback'),
            'amount' => Session::get('amount'),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => "Inv" . Date('YmdH') . rand(1000, 10000)
        );
        $requestbodyJson = json_encode($requestbody);

        $header = array(
            'Content-Type:application/json',
            'Authorization:' . Session::get('bkash_token'),
            'X-APP-Key:' . config('services.bkash.app_key')
        );

        $url = curl_init($this->baseUrl() . 'checkout/create');
        curl_setopt($url, CURLOPT_HTTPHEADER, $header);
        curl_setopt($url, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($url, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($url, CURLOPT_POSTFIELDS, $requestbodyJson);
        curl_setopt($url, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($url, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        $resultdata = curl_exec($url);
        curl_close($url);

        return redirect(json_decode($resultdata)->bkashURL);
    }

    public function getToken()
    {
        $request_data = array('app_key' => config('services.bkash.app_key'), 'app_secret' => config('services.bkash.app_secret'));
        $request_data_json = json_encode($request_data);

        $header = array(
            'Content-Type:application/json',
            'username:' . config('services.bkash.username'),
            'password:' . config('services.bkash.password')
        );

        $url = curl_init($this->baseUrl() . 'checkout/token/grant');
        curl_setopt($url, CURLOPT_HTTPHEADER, $header);
        curl_setopt($url, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($url, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($url, CURLOPT_POSTFIELDS, $request_data_json);
        curl_setopt($url, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($url, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);

        $resultdata = curl_exec($url);
        curl_close($url);

        $token = json_decode($resultdata)->id_token;
        return $token;
    }

    public function callback(Request $request)
    {
        $allRequest = $request->all();
        if (isset($allRequest['status']) && $allRequest['status'] == 'success'){
            $resultdata = $this->execute($allRequest['paymentID']);
            if (!$resultdata){
                $resultdata = $this->query($allRequest['paymentID']);
            }

            Session::forget(['payment_details', 'bkash_verified']);
            Session::put('payment_details', $resultdata);
            $response = json_decode($resultdata, true);

            if (isset($response['statusCode']) && $response['statusCode'] == "0000" && isset($response['transactionStatus']) && $response['transactionStatus'] == "Completed") {
                Session::put('bkash_verified', true);
                return redirect()->route('bkash.success');
            } else if (isset($response['transactionStatus']) && $response['transactionStatus'] == "Initiated") {
                return redirect()->route('bkash.create_payment');
            }
            return view('frontend.bkash.fail')->with(['errorMessage' => $response['statusMessage']]);
            
        }else if (isset($allRequest['status']) && $allRequest['status'] == 'cancel'){
            return view('frontend.bkash.fail')->with(['errorMessage' => 'Payment Cancelled']);
        }else{
            return view('frontend.bkash.fail')->with(['errorMessage' => 'Payment Failure']);
        }
        
        // $allRequest = $request->all();
        // if (isset($allRequest['status']) && $allRequest['status'] == 'failure') {
        //     return view('frontend.bkash.fail')->with([
        //         'errorMessage' => 'Payment Failure'
        //     ]);
        // } else if (isset($allRequest['status']) && $allRequest['status'] == 'cancel') {
        //     return view('frontend.bkash.fail')->with([
        //         'errorMessage' => 'Payment Cancelled'
        //     ]);
        // } else {

        //     $resultdata = $this->execute($allRequest['paymentID']);
        //     Session::forget('payment_details');
        //     Session::put('payment_details', $resultdata);

        //     $result_data_array = json_decode($resultdata, true);
        //     if (array_key_exists("statusCode", $result_data_array) && $result_data_array['statusCode'] != '0000') {
        //         return view('frontend.bkash.fail')->with([
        //             'errorMessage' => $result_data_array['statusMessage'],
        //         ]);
        //     } else if (array_key_exists("statusMessage", $result_data_array)) {
        //         // if execute api failed to response
        //         sleep(1);
        //         $resultdata = json_decode($this->query($allRequest['paymentID']));

        //         if ($resultdata->transactionStatus == 'Initiated') {
        //             return redirect()->route('bkash.create_payment');
        //         }
        //     }

        //     return redirect()->route('bkash.success');
        // }
    }

    public function execute($paymentID)
    {

        $auth = Session::get('bkash_token');

        $requestbody = array(
            'paymentID' => $paymentID
        );
        $requestbodyJson = json_encode($requestbody);

        $header = array(
            'Content-Type:application/json',
            'Authorization:' . $auth,
            'X-APP-Key:' . config('services.bkash.app_key')
        );

        $url = curl_init($this->baseUrl() . 'checkout/execute');
        curl_setopt($url, CURLOPT_HTTPHEADER, $header);
        curl_setopt($url, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($url, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($url, CURLOPT_POSTFIELDS, $requestbodyJson);
        curl_setopt($url, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($url, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        $resultdata = curl_exec($url);
        curl_close($url);

        return $resultdata;
    }

    public function query($paymentID)
    {

        $auth = Session::get('bkash_token');

        $requestbody = array(
            'paymentID' => $paymentID
        );
        $requestbodyJson = json_encode($requestbody);

        $header = array(
            'Content-Type:application/json',
            'Authorization:' . $auth,
            'X-APP-Key:' . config('services.bkash.app_key')
        );

        $url = curl_init($this->baseUrl() . 'checkout/payment/status');
        curl_setopt($url, CURLOPT_HTTPHEADER, $header);
        curl_setopt($url, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($url, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($url, CURLOPT_POSTFIELDS, $requestbodyJson);
        curl_setopt($url, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($url, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        $resultdata = curl_exec($url);
        curl_close($url);

        return $resultdata;
    }


    public function success(Request $request)
    {
        $rawDetails = Session::get('payment_details');
        $verified = Session::get('bkash_verified') === true;
        $decoded = is_string($rawDetails) ? json_decode($rawDetails, true) : null;

        if (
            !$verified ||
            !is_array($decoded) ||
            ($decoded['statusCode'] ?? null) !== '0000' ||
            ($decoded['transactionStatus'] ?? null) !== 'Completed'
        ) {
            flash(translate('Payment failed'))->error();
            return redirect()->route('home');
        }

        $paymentId = (string) ($decoded['paymentID'] ?? '');
        $verifier = new PaymentVerificationUtility();
        if ($paymentId !== '' && $verifier->hasProcessedTransaction('bkash_' . $paymentId, 'bkash')) {
            flash(translate('Payment already processed'))->warning();
            return redirect()->route('home');
        }
        if ($paymentId !== '') {
            $verifier->markTransactionProcessed('bkash_' . $paymentId);
        }

        Session::forget(['bkash_verified', 'payment_details']);
        $payment_type = Session::get('payment_type');

        if ($payment_type == 'cart_payment') {
            return (new CheckoutController)->checkout_done(Session::get('combined_order_id'), $rawDetails);
        }
        if ($payment_type == 'wallet_payment') {
            return (new WalletController)->wallet_payment_done(Session::get('payment_data'), $rawDetails);
        }
        if ($payment_type == 'customer_package_payment') {
            return (new CustomerPackageController)->purchase_payment_done(Session::get('payment_data'), $rawDetails);
        }
        if ($payment_type == 'seller_package_payment') {
            return (new SellerPackageController)->purchase_payment_done(Session::get('payment_data'), $rawDetails);
        }

        flash(translate('Payment failed'))->error();
        return redirect()->route('home');
    }
}
