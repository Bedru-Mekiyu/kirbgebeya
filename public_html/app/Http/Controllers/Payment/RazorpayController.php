<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CombinedOrder;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\SellerPackageController;
use App\Models\User;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Support\Facades\Auth;
use Razorpay\Api\Api;
use Session;


class RazorpayController extends Controller
{
    public function pay(Request $request)
    {
        $payment_track = array();
        $api = new Api(env('RAZOR_KEY'), env('RAZOR_SECRET'));
        if (Session::has('payment_type')) {
            if (Session::get('payment_type') == 'cart_payment') {

                $combined_order = CombinedOrder::findOrFail(Session::get('combined_order_id'));
                $res = $api->order->create(array('receipt' => '123', 'amount' => round($combined_order->grand_total) * 100, 'currency' => 'INR', 'notes' => array('key1' => 'value3', 'key2' => 'value2')));

                return view('frontend.razor_wallet.order_payment_Razorpay', compact('combined_order', 'res'));
            } elseif (Session::get('payment_type') == 'wallet_payment') {

                $res = $api->order->create(array('receipt' => '123', 'amount' => Session::get('payment_data')['amount'] * 100, 'currency' => 'INR', 'notes' => array('key1' => 'value3', 'key2' => 'value2')));
                return view('frontend.razor_wallet.wallet_payment_Razorpay', compact('res'));
            } elseif (Session::get('payment_type') == 'customer_package_payment') {

                $customer_package = \App\Models\CustomerPackage::findOrFail(Session::get('payment_data')['customer_package_id']);
                $res = $api->order->create(array('receipt' => '123', 'amount' => $customer_package->amount * 100, 'currency' => 'INR', 'notes' => array('key1' => 'value3', 'key2' => 'value2')));

                return view('frontend.razor_wallet.customer_package_payment_Razorpay', compact('res'));
            } elseif (Session::get('payment_type') == 'seller_package_payment') {

                $seller_package = \App\Models\SellerPackage::findOrFail(Session::get('payment_data')['seller_package_id']);
                $res = $api->order->create(array('receipt' => '123', 'amount' => $seller_package->amount * 100, 'currency' => 'INR', 'notes' => array('key1' => 'value3', 'key2' => 'value2')));

                return view('frontend.razor_wallet.seller_package_payment_Razorpay', compact('res'));
            }
        }
    }

    public function payment(Request $request)
    {
        $input = $request->all();
        if (empty($input['razorpay_payment_id']) || empty($input['razorpay_order_id']) || empty($input['razorpay_signature'])) {
            \Session::put('error', translate('Payment verification failed'));
            return redirect()->route('home');
        }

        $api = new Api(
            config('services.razorpay.key') ?: env('RAZOR_KEY'),
            config('services.razorpay.secret') ?: env('RAZOR_SECRET')
        );

        try {
            $attributes = array(
                'razorpay_order_id' => $input['razorpay_order_id'],
                'razorpay_payment_id' => $input['razorpay_payment_id'],
                'razorpay_signature' => $input['razorpay_signature']
            );
            $api->utility->verifyPaymentSignature($attributes);

            $payment = $api->payment->fetch($input['razorpay_payment_id']);
            $response = $payment;

            if (($payment['status'] ?? null) !== 'captured') {
                $response = $payment->capture(array('amount' => $payment['amount']));
            }
        } catch (\Exception $e) {
            \Session::put('error', $e->getMessage());
            return redirect()->route('home');
        }

        if (!Auth::check() && !empty($payment->notes['user_id'])) {
            $user = User::find((int) $payment->notes['user_id']);
            if ($user) {
                Auth::login($user);
            }
        }

        $paymentId = (string) ($response['id'] ?? $input['razorpay_payment_id']);
        $verifiedAmount = ((float) ($response['amount'] ?? 0)) / 100;
        $payment_detalis = json_encode(array(
            'id' => $paymentId,
            'method' => $response['method'] ?? null,
            'amount' => $response['amount'] ?? 0,
            'currency' => $response['currency'] ?? null,
        ));

        if (Session::has('payment_type')) {
            $paymentType = (string) Session::get('payment_type');
            $paymentData = Session::get('payment_data');
            $combinedOrderId = Session::get('combined_order_id');
            $verifier = app(PaymentVerificationUtility::class);

            if (!$verifier->claimAndVerifyWebTransaction(
                'web_razorpay:' . $paymentId,
                $paymentType,
                $verifiedAmount,
                $combinedOrderId,
                is_array($paymentData) ? $paymentData : null
            )) {
                \Session::put('error', translate('Payment verification failed'));
                return redirect()->route('home');
            }

            if ($paymentType == 'cart_payment') {
                return (new CheckoutController)->checkout_done($combinedOrderId, $payment_detalis);
            } elseif ($paymentType == 'wallet_payment') {
                $paymentData['amount'] = $verifiedAmount;
                return (new WalletController)->wallet_payment_done($paymentData, $payment_detalis);
            } elseif ($paymentType == 'customer_package_payment') {
                return (new CustomerPackageController)->purchase_payment_done($paymentData, $payment_detalis);
            } elseif ($paymentType == 'seller_package_payment') {
                return (new SellerPackageController)->purchase_payment_done($paymentData, $payment_detalis);
            }
        }

        return redirect()->route('home');
    }
}
