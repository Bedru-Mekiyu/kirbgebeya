<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CheckoutController;
use App\Models\CombinedOrder;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;
use App\Utility\PayfastUtility;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Http\Controllers\SellerPackageController;
use App\Models\SellerPackagePayment;
use Session;
use Auth;

class PayfastController extends Controller
{
    public function __construct()
    {

    }

    //sample ITN Payload
    /*$ITN_Payload = [
    'm_payment_id' => 'SuperUnique1',
    'pf_payment_id' => '1089250',
    'payment_status' => 'COMPLETE',
    'item_name' => 'test+product',
    'item_description' => ,
    'amount_gross' => 200.00,
    'amount_fee' => -4.60,
    'amount_net' => 195.40,
    'custom_str1' => ,
    'custom_str2' => ,
    'custom_str3' => ,
    'custom_str4' => ,
    'custom_str5' => ,
    'custom_int1' => ,
    'custom_int2' => ,
    'custom_int3' => ,
    'custom_int4' => ,
    'custom_int5' => ,
    'name_first' => ,
    'name_last' => ,
    'email_address' => ,
    'merchant_id' => '10012577',
    'signature' => 'ad8e7685c9522c24365d7ccea8cb3db7'
    ];*/


    public function pay(Request $request){
        if(Session::has('payment_type')){
            if(Session::get('payment_type') == 'cart_payment'){
                $combined_order = CombinedOrder::findOrFail($request->session()->get('combined_order_id'));

                $combined_order_id = $combined_order->id;
                $amount = $combined_order->grand_total;

                return PayfastUtility::create_checkout_form($combined_order_id, $amount);
            }
            elseif (Session::get('payment_type') == 'wallet_payment') {
                $user_id = Auth::user()->id;
                $amount = $request->amount;
                return PayfastUtility::create_wallet_form($user_id, $amount);
            }
            elseif (Session::get('payment_type') == 'customer_package_payment') {
                $customer_package = CustomerPackage::findOrFail(Session::get('payment_data')['customer_package_id']);
                $user_id = Auth::user()->id;
                $package_id = $request->customer_package_id;
                $amount = $customer_package->amount;

                return PayfastUtility::create_customer_package_form($user_id, $package_id, $amount);
            }
            elseif (Session::get('payment_type') == 'seller_package_payment') {
                $seller_package = SellerPackage::findOrFail(Session::get('payment_data')['seller_package_id']);
                $user_id = Auth::user()->id;
                $package_id = $request->seller_package_id;
                $amount = $seller_package->amount;
    
                return PayfastUtility::create_seller_package_form($user_id, $package_id, $amount);
            }
        }

        
    }
    
    //checkout related functions ------------------------------------<starts>
    private static function verifyNotifyRequest(Request $request): ?array
    {
        return PayfastUtility::verifyItn($request->all());
    }

    public function checkout_notify(Request $request)
    {
        $pfData = self::verifyNotifyRequest($request);
        if ($pfData === null) {
            return response('Invalid notification', 400);
        }

        $pfPaymentId = (string) $pfData['pf_payment_id'];
        if (PayfastUtility::hasProcessedPaymentId($pfPaymentId)) {
            return response('Already processed', 409);
        }

        $combinedOrder = CombinedOrder::find($pfData['custom_str1'] ?? null);
        if (!$combinedOrder || !PayfastUtility::pfValidPaymentData($combinedOrder->grand_total, $pfData)) {
            return response('Payment validation failed', 400);
        }

        PayfastUtility::markPaymentIdProcessed($pfPaymentId);
        return self::checkout_success($combinedOrder->id, $pfData);
    }

    public static function checkout_return()
    {
        Session::put('cart', collect([]));
        Session::forget('payment_type');
        Session::forget('delivery_info');
        Session::forget('coupon_id');
        Session::forget('coupon_discount');

        flash(translate('Payment process completed'))->success();
        return redirect()->route('order_confirmed');
    }

    public static function checkout_cancel()
    {
        return self::checkout_incomplete();
    }

    public static function checkout_success($order_id, $responses)
    {
        $payment_details = json_encode($responses);
        $checkoutController = new CheckoutController;
        return $checkoutController->checkout_done($order_id, $payment_details);
    }

    public static function checkout_incomplete()
    {
        Session::forget('combined_order_id');
        flash(translate("Incomplete"))->error();
        return redirect()->route('home');
    }
    //checkout related functions ------------------------------------<ends>

    //wallet related functions ------------------------------------<starts>
    public function wallet_notify(Request $request)
    {
        $pfData = self::verifyNotifyRequest($request);
        if ($pfData === null) {
            return response('Invalid notification', 400);
        }

        $pfPaymentId = (string) $pfData['pf_payment_id'];
        if (PayfastUtility::hasProcessedPaymentId($pfPaymentId)) {
            return response('Already processed', 409);
        }

        $user = User::find($pfData['custom_str1'] ?? null);
        $amount = (float) ($pfData['amount_gross'] ?? 0);
        if (!$user || $amount <= 0) {
            return response('Payment validation failed', 400);
        }

        PayfastUtility::markPaymentIdProcessed($pfPaymentId);
        wallet_payment_done($user->id, $amount, 'payfast', json_encode($pfData));

        return response('OK', 200);
    }

    public static function wallet_return()
    {
        Session::forget('payment_data');
        Session::forget('payment_type');

        flash(translate('Payment process completed'))->success();
        return redirect()->route('wallet.index');
    }

    public static function wallet_cancel()
    {
        return self::wallet_incomplete();
    }

    public static function wallet_success($id, $amount, $payment_details)
    {
        wallet_payment_done($id, $amount, 'payfast', json_encode($payment_details));
    }

    public static function wallet_incomplete()
    {
        Session::forget('payment_data');
        flash(translate('Payment Incomplete'))->error();
        return redirect()->route('home');
    }
    //wallet related functions ------------------------------------<ends>

    //customer package related functions ------------------------------------<starts>
    public function customer_package_notify(Request $request)
    {
        $pfData = self::verifyNotifyRequest($request);
        if ($pfData === null) {
            return response('Invalid notification', 400);
        }

        $pfPaymentId = (string) $pfData['pf_payment_id'];
        if (PayfastUtility::hasProcessedPaymentId($pfPaymentId)) {
            return response('Already processed', 409);
        }

        $user = User::find($pfData['custom_str1'] ?? null);
        $package = CustomerPackage::find($pfData['custom_str2'] ?? null);
        if (!$user || !$package || !PayfastUtility::pfValidPaymentData($package->amount, $pfData)) {
            return response('Payment validation failed', 400);
        }

        PayfastUtility::markPaymentIdProcessed($pfPaymentId);
        customer_purchase_payment_done($user->id, $package->id);

        return response('OK', 200);
    }

    public static function customer_package_return()
    {
        Session::forget('payment_data');
        flash(translate('Payment process completed'))->success();
        return redirect()->route('dashboard');
    }

    public static function customer_package_cancel()
    {
        return self::customer_package_incomplete();
    }

    public static function customer_package_success($id, $customer_package_id, $payment_details)
    {
        customer_purchase_payment_done($id, $customer_package_id);
    }

    public static function customer_package_incomplete()
    {
        Session::forget('payment_data');
        flash(translate("Payment Incomplete"))->error();
        return redirect()->route('home');
    }
    //customer package related functions ------------------------------------<ends>

    //Seller package related functions ------------------------------------<starts>
    public function seller_package_notify(Request $request)
    {
        $pfData = self::verifyNotifyRequest($request);
        if ($pfData === null) {
            return response('Invalid notification', 400);
        }

        $pfPaymentId = (string) $pfData['pf_payment_id'];
        if (PayfastUtility::hasProcessedPaymentId($pfPaymentId)) {
            return response('Already processed', 409);
        }

        $user = User::find($pfData['custom_str1'] ?? null);
        $package = SellerPackage::find($pfData['custom_str2'] ?? null);
        if (!$user || !$user->shop || !$package || !PayfastUtility::pfValidPaymentData($package->amount, $pfData)) {
            return response('Payment validation failed', 400);
        }

        PayfastUtility::markPaymentIdProcessed($pfPaymentId);
        seller_purchase_payment_done($user->id, $package->id, (float) $pfData['amount_gross'], 'payfast', json_encode($pfData));

        return response('OK', 200);
    }

    public static function seller_package_payment_return()
    {
        Session::forget('payment_data');
        Session::forget('payment_type');
        flash(translate('Payment process completed'))->success();
        return redirect()->route('seller.dashboard');
    }

    public static function seller_package_payment_cancel()
    {
        return self::seller_package_incomplete();
    }

    public static function seller_package_success($id, $seller_package_id, $payment_details)
    {
        $package = SellerPackage::findOrFail($seller_package_id);
        seller_purchase_payment_done($id, $package->id, $package->amount, 'payfast', json_encode($payment_details));
    }

    public static function seller_package_incomplete()
    {
        Session::forget('payment_data');
        flash(translate("Payment Incomplete"))->error();
        return redirect()->route('home');
    }
    //seller package related functions ------------------------------------<ends>


}
