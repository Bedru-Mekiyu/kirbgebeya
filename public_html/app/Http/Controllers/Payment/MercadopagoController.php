<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\SellerPackageController;
use App\Http\Controllers\WalletController;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Session;
use Auth;

class MercadopagoController extends Controller
{
    public function pay()
    {
        $amount = 0;
        if (Session::has('payment_type')) {
            if (Session::get('payment_type') == 'cart_payment') {
                $combined_order = CombinedOrder::findOrFail(Session::get('combined_order_id'));
                $amount = round($combined_order->grand_total);
                $combined_order_id = $combined_order->id;
                $billname = 'Ecommerce Cart Payment';
                $first_name = json_decode($combined_order->shipping_address)->name;
                $phone = json_decode($combined_order->shipping_address)->phone;
                $email = json_decode($combined_order->shipping_address)->email;
                $success_url = url('/mercadopago/payment/done');
                $fail_url = url('/mercadopago/payment/cancel');
            } elseif (Session::get('payment_type') == 'wallet_payment') {
                $amount = Session::get('payment_data')['amount'];
                $combined_order_id = rand(10000, 99999);
                $billname = 'Wallet Payment';
                $first_name = Auth::user()->name;
                $phone = (Auth::user()->phone != null) ? Auth::user()->phone : '123456789';
                $email = (Auth::user()->email != null) ? Auth::user()->email : 'example@example.com';
                $success_url = url('/mercadopago/payment/done');
                $fail_url = url('/mercadopago/payment/cancel');
            } elseif (Session::get('payment_type') == 'customer_package_payment') {
                $customer_package = CustomerPackage::findOrFail(Session::get('payment_data')['customer_package_id']);
                $amount = round($customer_package->amount);
                $combined_order_id = rand(10000, 99999);
                $billname = 'Customer Package Payment';
                $first_name = Auth::user()->name;
                $phone = (Auth::user()->phone != null) ? Auth::user()->phone : '123456789';
                $email = (Auth::user()->email != null) ? Auth::user()->email : 'example@example.com';
                $success_url = url('/mercadopago/payment/done');
                $fail_url = url('/mercadopago/payment/cancel');
            } elseif (Session::get('payment_type') == 'seller_package_payment') {
                $seller_package = SellerPackage::findOrFail(Session::get('payment_data')['seller_package_id']);
                $amount = round($seller_package->amount);
                $combined_order_id = rand(10000, 99999);
                $billname = 'Seller Package Payment';
                $first_name = Auth::user()->name;
                $phone = (Auth::user()->phone != null) ? Auth::user()->phone : '123456789';
                $email = (Auth::user()->email != null) ? Auth::user()->email : 'example@example.com';
                $success_url = url('/mercadopago/payment/done');
                $fail_url = url('/mercadopago/payment/cancel');
            }
        }
        Session::put('mercadopago_expected_amount', (float) $amount);
        Session::put('mercadopago_reference', (string) ($combined_order_id ?? ''));

        return view('frontend.payment.mercadopago', compact('combined_order_id', 'billname', 'phone', 'amount', 'first_name', 'email', 'success_url', 'fail_url'));
    }



    public function paymentstatus(Request $request)
    {
        $paymentId = (string) ($request->input('payment_id') ?: $request->input('collection_id') ?: '');
        $accessToken = (string) (config('mercadopago.access') ?: env('MERCADOPAGO_ACCESS', ''));
        $expectedAmount = (float) Session::get('mercadopago_expected_amount', 0);

        if ($paymentId === '' || !preg_match('/^[A-Za-z0-9\-_]{1,80}$/', $paymentId) || $accessToken === '' || $expectedAmount <= 0) {
            flash(translate('Payment verification failed'))->error();
            return redirect()->route('home');
        }

        $verifier = new PaymentVerificationUtility();
        $txKey = 'mp_' . $paymentId;
        if ($verifier->hasProcessedTransaction($txKey, 'mercadopago')) {
            flash(translate('Payment already processed'))->warning();
            return redirect()->route('home');
        }

        try {
            $mpResponse = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(15)
                ->get("https://api.mercadopago.com/v1/payments/{$paymentId}");
        } catch (\Throwable $e) {
            flash(translate('Payment verification failed'))->error();
            return redirect()->route('home');
        }

        $mpData = $mpResponse->json();
        $status = $mpData['status'] ?? null;
        $paidAmount = (float) ($mpData['transaction_amount'] ?? 0);

        if (!$mpResponse->successful() || $status !== 'approved' || ($paidAmount + 0.01) < $expectedAmount) {
            flash(translate('Payment is cancelled'))->error();
            return redirect()->route('home');
        }

        $verifier->markTransactionProcessed($txKey);
        Session::forget(['mercadopago_expected_amount', 'mercadopago_reference']);

        $payment = ['status' => 'Success', 'payment_id' => $paymentId, 'amount' => $paidAmount];
        $payment_type = Session::get('payment_type');

        if ($payment_type == 'cart_payment') {
            flash(translate("Your order has been placed successfully"))->success();
            return (new CheckoutController)->checkout_done(session()->get('combined_order_id'), json_encode($payment));
        }

        if ($payment_type == 'wallet_payment') {
            return (new WalletController)->wallet_payment_done(session()->get('payment_data'), json_encode($payment));
        }

        if ($payment_type == 'customer_package_payment') {
            return (new CustomerPackageController)->purchase_payment_done(session()->get('payment_data'), json_encode($payment));
        }
        if ($payment_type == 'seller_package_payment') {
            return (new SellerPackageController)->purchase_payment_done(session()->get('payment_data'), json_encode($payment));
        }

        flash(translate('Payment is cancelled'))->error();
        return redirect()->route('home');
    }

    public function callback()
    {

        $response = request()->all(['collection_id', 'collection_status', 'payment_id', 'status', 'preference_id']);
        //Log::info($response);
        flash(translate('Payment is cancelled'))->error();
        return redirect()->route('home');
    }
}
