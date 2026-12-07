<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\SellerPackageController;
use App\Http\Controllers\WalletController;
use App\Models\CombinedOrder;
use App\Utility\PaymentVerificationUtility;
use Session;
use Auth;
use Exception;
use Rave as Flutterwave;

class FlutterwaveController extends Controller
{
    public function pay()
    {
        if(Session::has('payment_type')){
            if(Session::get('payment_type') == 'cart_payment'){
                $combined_order = CombinedOrder::findOrFail(Session::get('combined_order_id'));
                return $this->initialize($combined_order->grand_total);
            }
            elseif (Session::get('payment_type') == 'wallet_payment') {
                return $this->initialize(Session::get('payment_data')['amount']);
            }
            elseif (Session::get('payment_type') == 'customer_package_payment') {
                $customer_package_id = Session::get('payment_data')['customer_package_id'];
                $package_details = CustomerPackage::findOrFail($customer_package_id);
                return $this->initialize($package_details->amount);
            }
            elseif (Session::get('payment_type') == 'seller_package_payment') {
                $seller_package_id = Session::get('payment_data')['seller_package_id'];
                $package_details = SellerPackage::findOrFail($seller_package_id);
                return $this->initialize($package_details->amount);
            }
        }
    }

    public function initialize($amount)
    {
        //This generates a payment reference
        $reference = Flutterwave::generateReference();

        // Enter the details of the payment
        $data = [
            'payment_options' => 'card,banktransfer',
            'amount' => $amount,
            'email' => Auth::user()->email,
            'tx_ref' => $reference,
            'currency' => config('services.flutterwave.currency_code'),
            'redirect_url' => route('flutterwave.callback'),
            'customer' => [
                'email' => Auth::user()->email,
                "phone_number" => Auth::user()->phone,
                "name" => Auth::user()->name
            ],

            "customizations" => [
                "title" => 'Payment',
                "description" => ""
            ]
        ];

        $payment = Flutterwave::initializePayment($data);


        if ($payment['status'] !== 'success') {
            // notify something went wrong
            return;
        }

        return redirect($payment['data']['link']);
    }

    /**
     * Obtain Rave callback information
     * @return void
     */
    public function callback()
    {
        $status = request()->status;

        //if payment is successful
        if ($status ==  'successful') {
            $transactionID = Flutterwave::getTransactionIDFromCallback();
            $data = Flutterwave::verifyTransaction($transactionID);

            try {
                $payment = $data['data'] ?? null;
                $payment_type = (string) Session::get('payment_type');
                $paymentData = Session::get('payment_data');
                $combinedOrderId = session()->get('combined_order_id');

                if (is_array($payment) && ($payment['status'] ?? null) === 'successful') {
                    $txId = (string) ($payment['id'] ?? $transactionID);
                    $verifiedAmount = (float) ($payment['amount'] ?? 0);
                    $verifier = app(PaymentVerificationUtility::class);

                    if (!$verifier->claimAndVerifyWebTransaction(
                        'web_flutterwave:' . $txId,
                        $payment_type,
                        $verifiedAmount,
                        $combinedOrderId,
                        is_array($paymentData) ? $paymentData : null
                    )) {
                        flash(translate('Payment verification failed'))->error();
                        return redirect()->route('home');
                    }

                    if ($payment_type == 'cart_payment') {
                        return (new CheckoutController)->checkout_done($combinedOrderId, json_encode($payment));
                    }

                    if ($payment_type == 'wallet_payment') {
                        $paymentData['amount'] = $verifiedAmount;
                        return (new WalletController)->wallet_payment_done($paymentData, json_encode($payment));
                    }

                    if ($payment_type == 'customer_package_payment') {
                        return (new CustomerPackageController)->purchase_payment_done($paymentData, json_encode($payment));
                    }

                    if ($payment_type == 'seller_package_payment') {
                        return (new SellerPackageController)->purchase_payment_done($paymentData, json_encode($payment));
                    }
                }
            } catch (Exception $e) {
                //dd($e);
            }
        }
        elseif ($status ==  'cancelled'){
            //Put desired action/code after transaction has been cancelled here
            flash(translate('Payment cancelled'))->error();
            return redirect()->route('home');
        }
        //Put desired action/code after transaction has failed here
        flash(translate('Payment failed'))->error();
        return redirect()->route('home');
    }
}
