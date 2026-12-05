<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\WalletController;
use App\Models\CombinedOrder;
use App\Models\Currency;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use Stripe\Exception\CardException;
use Stripe\PaymentIntent;
use Stripe\Stripe;

class StripeController extends Controller
{
    public function stripe(Request $request)
    {
        $data['payment_type'] = $request->payment_type;
        $data['combined_order_id'] = $request->combined_order_id;
        $data['amount'] = $request->amount;
        $data['user_id'] = $request->user_id;
        $data['package_id'] = 0;


        if(isset($request->package_id)) {
            $data['package_id'] = $request->package_id;
        }
        
        return view('frontend.payment.stripe_app', $data);
    }

    public function create_checkout_session(Request $request)
    {
        $amount = 0;

        if ($request->payment_type == 'cart_payment') {
            $combined_order = CombinedOrder::findOrFail($request->combined_order_id);
            $amount = round($combined_order->grand_total * 100);
        } elseif ($request->payment_type == 'wallet_payment') {
            $amount = round(((float) $request->amount) * 100);
        } elseif ($request->payment_type == 'customer_package_payment') {
            $package = CustomerPackage::findOrFail($request->package_id);
            $amount = round($package->amount * 100);
        } elseif ($request->payment_type == 'seller_package_payment') {
            $package = SellerPackage::findOrFail($request->package_id);
            $amount = round($package->amount * 100);
        }

        $data = array();
        $data['payment_type'] = $request->payment_type;
        $data['combined_order_id'] = $request->combined_order_id;
        $data['amount'] = $amount / 100;
        $data['user_id'] = $request->user_id;
        $data['package_id'] = $request->package_id;

        \Stripe\Stripe::setApiKey(config('services.stripe.secret') ?: env('STRIPE_SECRET'));

        $session = \Stripe\Checkout\Session::create([
            'payment_method_types' => ['card'],
            'line_items' => [
                [
                    'price_data' => [
                        'currency' => Currency::findOrFail(get_setting('system_default_currency'))->code,
                        'product_data' => [
                            'name' => "Payment"
                        ],
                        'unit_amount' => $amount,
                    ],
                    'quantity' => 1,
                ]
            ],
            'mode' => 'payment',
            'client_reference_id' => json_encode($data),
            // 'success_url' => route('api.stripe.success', $data),
            'success_url' => env('APP_URL') . "/api/v2/stripe/success?session_id={CHECKOUT_SESSION_ID}",
            'cancel_url' => route('api.stripe.cancel'),
        ]);

        return response()->json(['id' => $session->id, 'status' => 200]);
    }

    public function payment_success(Request $request)
    {
        $stripe = new \Stripe\StripeClient(config('services.stripe.secret') ?: env('STRIPE_SECRET'));

        try {
            $session = $stripe->checkout->sessions->retrieve((string) $request->session_id);
            if (($session->status ?? null) !== 'complete' || ($session->payment_status ?? null) !== 'paid') {
                return response()->json(['result' => false, 'message' => translate("Payment is failed")], 400);
            }

            $decoded_reference_data = json_decode((string) $session->client_reference_id);
            if (!is_object($decoded_reference_data)) {
                return response()->json(['result' => false, 'message' => translate("Payment is failed")], 400);
            }

            $sessionId = (string) $session->id;
            $verifiedAmount = ((float) ($session->amount_total ?? 0)) / 100;

            return app(PaymentVerificationUtility::class)->settleVerifiedApiPayment(
                'Stripe',
                'stripe:' . $sessionId,
                $sessionId,
                (string) ($decoded_reference_data->payment_type ?? ''),
                isset($decoded_reference_data->user_id) ? (int) $decoded_reference_data->user_id : null,
                $verifiedAmount,
                $decoded_reference_data->combined_order_id ?? null,
                $decoded_reference_data->package_id ?? null,
                json_encode([
                    'id' => $sessionId,
                    'status' => $session->status,
                    'payment_status' => $session->payment_status,
                    'amount_total' => $session->amount_total,
                ])
            );
        } catch (\Exception $e) {
            return response()->json(['result' => false, 'message' => translate("Payment is failed")], 400);
        }
    }

    public function cancel(Request $request)
    {
        return response()->json(['result' => false, 'message' => translate("Payment is cancelled")]);
    }
}
