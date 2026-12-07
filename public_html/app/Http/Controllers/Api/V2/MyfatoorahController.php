<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\CheckoutController;
use MyFatoorah\Library\PaymentMyfatoorahApiV2;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\SellerPackageController;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Models\User;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use Session;
use Redirect;

class MyfatoorahController extends Controller
{
    public $mfObj;

    private function ensureMfObj(): void
    {
        if ($this->mfObj !== null) {
            return;
        }
        if (class_exists('MyFatoorah\Library\PaymentMyfatoorahApiV2')) {
            $this->mfObj = new PaymentMyfatoorahApiV2(config('services.myfatoorah.token'), config('services.myfatoorah.country_iso'), get_setting('myfatoorah_sandbox') == 1 ? true : false);
        }
    }

    /**
     * Create MyFatoorah invoice 
     *
     * @return \Illuminate\Http\Response
     */

    public function pay(Request $request)
    {
        $this->ensureMfObj();

        $payment_type = $request->payment_type;
        $combined_order_id = $request->combined_order_id;
        $amount = $request->amount;
        $user = User::find($request->user_id);

        if ($payment_type == 'cart_payment') {
            $combined_order = CombinedOrder::findOrFail($combined_order_id);
            $amount = $combined_order->grand_total;
            $CustomerReference =  $payment_type . '-' . $combined_order->id . '-' . $user->id;
        } elseif ($payment_type == 'wallet_payment') {
            $amount = $request->amount;
            $CustomerReference = $payment_type . '-' . $amount . '-' . $user->id;
        } elseif ($payment_type == 'customer_package_payment') {
            $customer_package = CustomerPackage::findOrFail($request->package_id);
            $amount = $customer_package->amount;
            $CustomerReference =  $payment_type . '-' . $customer_package->id . '-' . $user->id;
        } elseif ($payment_type == 'seller_package_payment') {
            $seller_package = SellerPackage::findOrFail($request->package_id);
            $amount = $seller_package->amount;
            $CustomerReference =  $payment_type . '-' . $seller_package->id . '-' . $user->id;
        }
        //
        $currency_code = \App\Models\Currency::find(get_setting('system_default_currency'))->code;
        $paymentMethodId = 0;
        $callbackURL = route('api.myfatoorah.callback');
        $data = [
            'InvoiceValue'       => $amount,
            'DisplayCurrencyIso' => $currency_code,
            'CallBackUrl'        => $callbackURL,
            'ErrorUrl'           => $callbackURL,
            'paymentMethodId'    => $paymentMethodId,
            'CustomerName'       => $user->name,
            'CustomerEmail'      => $user->email ?? 'test@test.com',
            'MobileCountryCode'  => '+965',
            'CustomerMobile'     => '12345678',
            'Language'           => 'en',
            'CustomerReference'  => $CustomerReference,
        ];
        try {
            $data            = $this->mfObj->getInvoiceURL($data, $paymentMethodId);
            if ($data['invoiceId']) {
                $checkoutUrl = $data['invoiceURL'];
                return Redirect::to($checkoutUrl);
            }
            return response()->json(['result' => false, 'message' => translate("Payment failed or got cancelled")]);
        } catch (\Exception $e) {
            // return  response()->json(['IsSuccess' => 'false', 'Message' => $e->getMessage()]);
            return response()->json(['result' => false, 'message' => translate("Payment failed or got cancelled")]);
        }
    }

    /**
     * Get MyFatoorah payment information
     * 
     * @return \Illuminate\Http\Response
     */

    public function callback(Request $request)
    {
        $this->ensureMfObj();
        try {
            $response = $this->mfObj->getPaymentStatus(request('paymentId'), 'PaymentId');
            if ($response && ($response->InvoiceStatus ?? null) === 'Paid') {
                $customerReference = explode("-", (string) ($response->CustomerReference ?? ''));
                $payment_type = (string) ($customerReference[0] ?? '');
                $invoiceId = (string) ($response->InvoiceId ?? request('paymentId') ?? '');
                $verifiedAmount = isset($response->InvoiceValue)
                    ? (float) $response->InvoiceValue
                    : (float) preg_replace('/[^0-9.]/', '', (string) ($response->InvoiceDisplayValue ?? '0'));

                $combinedOrderId = $payment_type === 'cart_payment' ? ($customerReference[1] ?? null) : null;
                $packageId = in_array($payment_type, ['customer_package_payment', 'seller_package_payment'], true)
                    ? ($customerReference[1] ?? null)
                    : null;
                $userId = isset($customerReference[2]) ? (int) $customerReference[2] : null;

                return app(PaymentVerificationUtility::class)->settleVerifiedApiPayment(
                    'My Fatoorah',
                    'myfatoorah:' . $invoiceId,
                    $invoiceId,
                    $payment_type,
                    $userId,
                    $verifiedAmount,
                    $combinedOrderId,
                    $packageId,
                    json_encode($response)
                );
            } else {
                return response()->json(['result' => false, 'message' => translate("Payment failed or got cancelled")], 400);
            }
        } catch (\Exception $e) {
            return response()->json(['result' => false, 'message' => translate("Payment failed or got cancelled")]);
        }
    }
}
