<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CombinedOrder;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\WalletController;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\SellerPackageController;
use App\Http\Controllers\SSLCommerz;
use App\Models\User;
use Session;
use Auth;

class SslcommerzController extends Controller
{
    public function pay(Request $request)
    {
        # Here you have to receive all the order data to initate the payment.
        # Lets your oder trnsaction informations are saving in a table called "orders"
        # In orders table order uniq identity is "order_id","order_status" field contain status of the transaction, "grand_total" is the order amount to be paid and "currency" is for storing Site Currency which will be checked with paid currency.
        if (Session::has('payment_type')) {
            if (Session::get('payment_type') == 'cart_payment') {
                $combined_order = CombinedOrder::findOrFail($request->session()->get('combined_order_id'));
                $post_data = array();
                $post_data['total_amount'] = $combined_order->grand_total; # You cant not pay less than 10
                $post_data['currency'] = "BDT";
                $post_data['tran_id'] = substr(md5($request->session()->get('combined_order_id')), 0, 10); // tran_id must be unique

                $post_data['value_a'] = $post_data['tran_id'];
                $post_data['value_b'] = $request->session()->get('combined_order_id');
                $post_data['value_c'] = $request->session()->get('payment_type');

                #Start to save these value  in session to pick in success page.
                // $_SESSION['payment_values']['tran_id']=$post_data['tran_id'];
                // $_SESSION['payment_values']['order_id']=$request->session()->get('order_id');
                // $_SESSION['payment_values']['payment_type']=$request->session()->get('payment_type');
                #End to save these value  in session to pick in success page.

                # CUSTOMER INFORMATION
                // $post_data['cus_name'] = $request->session()->get('shipping_info')['name'];
                // $post_data['cus_add1'] = $request->session()->get('shipping_info')['address'];
                // $post_data['cus_city'] = $request->session()->get('shipping_info')['city'];
                // $post_data['cus_postcode'] = $request->session()->get('shipping_info')['postal_code'];
                // $post_data['cus_country'] = $request->session()->get('shipping_info')['country'];
                // $post_data['cus_phone'] = $request->session()->get('shipping_info')['phone'];
                // $post_data['cus_email'] = $request->session()->get('shipping_info')['email'];

            } elseif (Session::get('payment_type') == 'wallet_payment') {
                $post_data = array();
                $post_data['total_amount'] = $request->session()->get('payment_data')['amount']; # You cant not pay less than 10
                $post_data['currency'] = "BDT";
                $post_data['tran_id'] = substr(md5(Auth::user()->id), 0, 10); // tran_id must be unique

                $post_data['value_a'] = $post_data['tran_id'];
                $post_data['value_b'] = $request->session()->get('payment_data')['amount'];
                $post_data['value_c'] = $request->session()->get('payment_type');
                $post_data['value_d'] = Auth::user()->id;

                #Start to save these value  in session to pick in success page.
                // $_SESSION['payment_values']['tran_id']=$post_data['tran_id'];
                // $_SESSION['payment_values']['payment_data']=$request->session()->get('payment_data');
                // $_SESSION['payment_values']['payment_type']=$request->session()->get('payment_type');
                #End to save these value  in session to pick in success page.

            } elseif (Session::get('payment_type') == 'customer_package_payment') {
                $customer_package = CustomerPackage::findOrFail(Session::get('payment_data')['customer_package_id']);
                $post_data = array();
                $post_data['total_amount'] = $customer_package->amount; # You cant not pay less than 10
                $post_data['currency'] = "BDT";
                $post_data['tran_id'] = substr(md5(Auth::user()->id), 0, 10); // tran_id must be unique

                $post_data['value_a'] = $post_data['tran_id'];
                $post_data['value_b'] = $request->session()->get('payment_data')['customer_package_id'];
                $post_data['value_c'] = $request->session()->get('payment_type');
                $post_data['value_d'] = Auth::user()->id;

                #Start to save these value  in session to pick in success page.
                // $_SESSION['payment_values']['tran_id']=$post_data['tran_id'];
                // $_SESSION['payment_values']['payment_data']=$request->session()->get('payment_data');
                // $_SESSION['payment_values']['payment_type']=$request->session()->get('payment_type');
                #End to save these value  in session to pick in success page.
            } elseif (Session::get('payment_type') == 'seller_package_payment') {
                $seller_package = SellerPackage::findOrFail(Session::get('payment_data')['seller_package_id']);
                $post_data = array();
                $post_data['total_amount'] = $seller_package->amount; # You cant not pay less than 10
                $post_data['currency'] = "BDT";
                $post_data['tran_id'] = substr(md5(Auth::user()->id), 0, 10); // tran_id must be unique

                $post_data['value_a'] = $post_data['tran_id'];
                $post_data['value_b'] = $request->session()->get('payment_data')['seller_package_id'];
                $post_data['value_c'] = $request->session()->get('payment_type');
                $post_data['value_d'] = Auth::user()->id;

                #Start to save these value  in session to pick in success page.
                // $_SESSION['payment_values']['tran_id']=$post_data['tran_id'];
                // $_SESSION['payment_values']['payment_data']=$request->session()->get('payment_data');
                // $_SESSION['payment_values']['payment_type']=$request->session()->get('payment_type');
                #End to save these value  in session to pick in success page.

            }

            # CUSTOMER INFORMATION
            $user = Auth::user();
            $post_data['cus_name'] = $user->name;
            $post_data['cus_add1'] = $user->address;
            $post_data['cus_city'] = $user->city;
            $post_data['cus_postcode'] = $user->postal_code;
            $post_data['cus_country'] = $user->country;
            $post_data['cus_phone'] = $user->phone;
            $post_data['cus_email'] = $user->email;
        }

        $server_name = $request->root() . "/";
        $post_data['success_url'] = $server_name . "sslcommerz/success";
        $post_data['fail_url'] = $server_name . "sslcommerz/fail";
        $post_data['cancel_url'] = $server_name . "sslcommerz/cancel";
        // dd($post_data);
        # SHIPMENT INFORMATION
        // $post_data['ship_name'] = 'ship_name';
        // $post_data['ship_add1 '] = 'Ship_add1';
        // $post_data['ship_add2'] = "";
        // $post_data['ship_city'] = "";
        // $post_data['ship_state'] = "";
        // $post_data['ship_postcode'] = "";
        // $post_data['ship_country'] = "Bangladesh";

        # OPTIONAL PARAMETERS
        // $post_data['value_a'] = "ref001";
        // $post_data['value_b'] = "ref002";
        // $post_data['value_c'] = "ref003";
        // $post_data['value_d'] = "ref004";

        $sslc = new SSLCommerz();

        # initiate(Transaction Data , false: Redirect to SSLCOMMERZ gateway/ true: Show all the Payement gateway here )
        $payment_options = $sslc->initiate($post_data, false);
        if ($payment_options instanceof \Symfony\Component\HttpFoundation\Response) {
            return $payment_options;
        }
        if (!is_array($payment_options)) {
            \Illuminate\Support\Facades\Log::warning('SSLCommerz initiate failed', ['response' => $payment_options]);
            flash(translate('Payment initiation failed.'))->error();
            return back();
        }
    }

    public function success(Request $request)
    {
        $sslc = new SSLCommerz();
        $verified = $sslc->verifyCallback($request->all());
        if ($verified === null) {
            flash(translate('Payment verification failed'))->error();
            return redirect()->route('home');
        }

        $valId = (string) ($verified->val_id ?? '');
        if ($sslc->hasProcessedValId($valId)) {
            flash(translate('Payment already processed'))->warning();
            return redirect()->route('home');
        }

        $paymentType = (string) ($verified->value_c ?? '');
        $valueB = $verified->value_b ?? null;
        $valueD = $verified->value_d ?? null;
        $paidAmount = strtoupper((string) ($verified->currency_type ?? 'BDT')) === 'BDT'
            ? (float) ($verified->amount ?? 0)
            : (float) ($verified->currency_amount ?? $verified->amount ?? 0);
        $payment = json_encode($verified);

        if ($paymentType === 'cart_payment' && $valueB) {
            $combinedOrder = CombinedOrder::find($valueB);
            if (!$combinedOrder || $paidAmount + 0.01 < (float) $combinedOrder->grand_total) {
                flash(translate('Payment verification failed'))->error();
                return redirect()->route('home');
            }
            $sslc->markValIdProcessed($valId);
            return (new CheckoutController)->checkout_done($combinedOrder->id, $payment);
        }

        $user = $valueD ? User::find($valueD) : null;
        if (!$user) {
            flash(translate('Payment verification failed'))->error();
            return redirect()->route('home');
        }

        $wasAuthenticated = Auth::check();
        if ($wasAuthenticated && (int) Auth::id() !== (int) $user->id) {
            abort(403);
        }

        if ($paymentType === 'wallet_payment') {
            if ($paidAmount <= 0) {
                flash(translate('Payment verification failed'))->error();
                return redirect()->route('home');
            }
            $sslc->markValIdProcessed($valId);
            wallet_payment_done($user->id, $paidAmount, 'sslcommerz', $payment);
            Session::forget('payment_data');
            Session::forget('payment_type');
            flash(translate('Recharge completed'))->success();
            return redirect()->route('wallet.index');
        }

        if (!$wasAuthenticated) {
            Auth::onceUsingId($user->id);
        }

        try {
            if ($paymentType === 'customer_package_payment' && $valueB) {
                $package = CustomerPackage::find($valueB);
                if (!$package || $paidAmount + 0.01 < (float) $package->amount) {
                    flash(translate('Payment verification failed'))->error();
                    return redirect()->route('home');
                }
                $data['customer_package_id'] = $package->id;
                $data['payment_method'] = 'sslcommerz';
                $sslc->markValIdProcessed($valId);
                return (new CustomerPackageController)->purchase_payment_done($data, $payment);
            }

            if ($paymentType === 'seller_package_payment' && $valueB) {
                $package = SellerPackage::find($valueB);
                if (!$package || !$user->shop || $paidAmount + 0.01 < (float) $package->amount) {
                    flash(translate('Payment verification failed'))->error();
                    return redirect()->route('home');
                }
                $data['seller_package_id'] = $package->id;
                $data['payment_method'] = 'sslcommerz';
                Session::put('payment_data', $data);
                $sslc->markValIdProcessed($valId);
                return (new SellerPackageController)->purchase_payment_done($data, $payment);
            }
        } finally {
            if (!$wasAuthenticated) {
                auth()->forgetGuards();
            }
        }

        flash(translate('Payment verification failed'))->error();
        return redirect()->route('home');
    }

    public function fail(Request $request)
    {
        $request->session()->forget('order_id');
        $request->session()->forget('payment_data');
        flash(translate('Payment Failed'))->warning();
        return redirect()->route('home');
    }

    public function cancel(Request $request)
    {
        $request->session()->forget('order_id');
        $request->session()->forget('payment_data');
        flash(translate('Payment cancelled'))->error();
        return redirect()->route('home');
    }

    public function ipn(Request $request)
    {
        if (!$request->input('tran_id') || !$request->input('val_id')) {
            return response('Invalid Data', 400);
        }

        $sslc = new SSLCommerz();
        $verified = $sslc->verifyCallback($request->all());
        if ($verified === null) {
            return response('validation Fail', 400);
        }

        $combinedOrderId = $verified->value_b ?? $request->session()->get('combined_order_id');
        $combinedOrder = $combinedOrderId ? CombinedOrder::find($combinedOrderId) : null;
        if (!$combinedOrder) {
            return response('Invalid Order', 404);
        }

        $paidAmount = (float) ($verified->amount ?? 0);
        if ($paidAmount + 0.01 < (float) $combinedOrder->grand_total) {
            return response('validation Fail', 400);
        }

        return response('Transaction is successfully Complete', 200);
    }
}
