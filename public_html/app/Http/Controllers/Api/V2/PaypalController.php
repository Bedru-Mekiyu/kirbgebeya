<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\WalletController;
use App\Models\CombinedOrder;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use PayPalCheckoutSdk\Core\PayPalHttpClient;
use PayPalCheckoutSdk\Core\ProductionEnvironment;
use PayPalCheckoutSdk\Core\SandboxEnvironment;
use PayPalCheckoutSdk\Orders\OrdersCaptureRequest;
use PayPalCheckoutSdk\Orders\OrdersCreateRequest;

class PaypalController extends Controller
{

    public function getUrl(Request $request)
    {
        // Creating an environment

        $clientId = config('services.paypal.client_id') ?: env('PAYPAL_CLIENT_ID');
        $clientSecret = config('services.paypal.client_secret') ?: env('PAYPAL_CLIENT_SECRET');

        if (get_setting('paypal_sandbox') == 1) {
            $environment = new SandboxEnvironment($clientId, $clientSecret);
        } else {
            $environment = new ProductionEnvironment($clientId, $clientSecret);
        }
        $client = new PayPalHttpClient($environment);

        $packageId = isset($request->package_id) ? $request->package_id : 0;
        if ($request->payment_type == 'cart_payment') {
            $combined_order = CombinedOrder::findOrFail($request->combined_order_id);
            $amount = $combined_order->grand_total;
        } elseif ($request->payment_type == 'wallet_payment') {
            $amount = $request->amount;
        } elseif ($request->payment_type == 'seller_package_payment') {
            $package = SellerPackage::findOrFail($packageId);
            $amount = $package->amount;
        } elseif ($request->payment_type == 'customer_package_payment') {
            $package = CustomerPackage::findOrFail($packageId);
            $amount = $package->amount;
        } else {
            return response()->json(['result' => false, 'url' => '', 'message' => translate('Invalid payment type')], 400);
        }

        $verifier = app(PaymentVerificationUtility::class);
        $ctxToken = $verifier->encodeSignedContext([
            'payment_type' => $request->payment_type,
            'combined_order_id' => $request->combined_order_id,
            'user_id' => $request->user_id,
            'package_id' => $packageId,
        ]);

        $order_create_request = new OrdersCreateRequest();
        $order_create_request->prefer('return=representation');
        $order_create_request->body = [
            "intent" => "CAPTURE",
            "purchase_units" => [[
                "reference_id" => rand(000000, 999999),
                "amount" => [
                    "value" => number_format($amount, 2, '.', ''),
                    "currency_code" => \App\Models\Currency::find(get_setting('system_default_currency'))->code
                ]
            ]],
            "application_context" => [
                "cancel_url" => route('api.paypal.cancel'),
                "return_url" => route('api.paypal.done', ['ctx' => $ctxToken]),
            ]
        ];

        try {
            // Call API with your client and get a response for your call
            $response = $client->execute($order_create_request);
            // If call returns body in response, you can get the deserialized version from the result attribute of the response
            //return Redirect::to($response->result->links[1]->href);
            return response()->json(['result' => true, 'url' => $response->result->links[1]->href, 'message' => "Found redirect url"]);
        } catch (\Exception $ex) {
            return response()->json(['result' => false, 'url' => '', 'message' => "Could not find redirect url"]);
        }
    }


    public function getCancel(Request $request)
    {
        return response()->json(['result' => true, 'message' => translate("Payment failed or got cancelled")]);
    }

    public function getDone(Request $request)
    {
        $verifier = app(PaymentVerificationUtility::class);
        $ctx = $verifier->decodeSignedContext($request->query('ctx'));
        if ($ctx === null) {
            return response()->json(['result' => false, 'message' => translate('Invalid or expired callback signature')], 403);
        }

        $clientId = config('services.paypal.client_id') ?: env('PAYPAL_CLIENT_ID');
        $clientSecret = config('services.paypal.client_secret') ?: env('PAYPAL_CLIENT_SECRET');

        if (get_setting('paypal_sandbox') == 1) {
            $environment = new SandboxEnvironment($clientId, $clientSecret);
        } else {
            $environment = new ProductionEnvironment($clientId, $clientSecret);
        }
        $client = new PayPalHttpClient($environment);

        $ordersCaptureRequest = new OrdersCaptureRequest($request->token);
        $ordersCaptureRequest->prefer('return=representation');
        try {
            $response = $client->execute($ordersCaptureRequest);
            $result = $response->result ?? null;
            if (!$result || strtoupper((string) ($result->status ?? '')) !== 'COMPLETED') {
                return response()->json(['result' => false, 'message' => translate("Payment failed")], 400);
            }

            $orderId = (string) ($result->id ?? $request->token);
            $captureAmount = $result->purchase_units[0]->payments->captures[0]->amount->value
                ?? ($result->purchase_units[0]->amount->value ?? 0);
            $verifiedAmount = (float) $captureAmount;

            return $verifier->settleVerifiedApiPayment(
                'Paypal',
                'paypal:' . $orderId,
                $orderId,
                (string) ($ctx['payment_type'] ?? ''),
                isset($ctx['user_id']) ? (int) $ctx['user_id'] : null,
                $verifiedAmount,
                $ctx['combined_order_id'] ?? null,
                $ctx['package_id'] ?? null,
                json_encode($response)
            );
        } catch (\Exception $ex) {
            return response()->json(['result' => false, 'message' => translate("Payment failed")], 400);
        }
    }

}
