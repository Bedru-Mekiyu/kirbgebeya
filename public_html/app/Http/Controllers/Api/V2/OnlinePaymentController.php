<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Api\V2\Controller;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;

class OnlinePaymentController extends Controller
{
    public function init(Request $request)
    {
        $controllerName = str_replace(' ', '', ucwords(str_replace('_payment', ' ', (string) $request->payment_option))) . 'Controller';
        $allowedControllers = [
            'MyfatoorahController',
            'KhaltiController',
            'PhonepeController',
            'PayfastController',
            'InstamojoController',
            'PaytmController',
            'AamarpayController',
        ];

        if (!in_array($controllerName, $allowedControllers, true)) {
            return response()->json([
                'result' => false,
                'message' => translate('Invalid payment method'),
            ], 400);
        }

        $directory = __NAMESPACE__ . '\\' . $controllerName;

        return (new $directory)->pay($request);
    }

    public function paymentSuccess(Request $request)
    {
        if (!$request->hasValidSignature()) {
            abort(403);
        }

        try {
            $txRef = trim((string) $request->query('tx_ref', ''));
            $verifiedAmount = (float) $request->query('amount', 0);

            $verifier = app(PaymentVerificationUtility::class);
            $result = $verifier->settleVerifiedApiPayment(
                (string) $request->query('payment_method', 'Instamojo'),
                'onlinepay:' . $txRef,
                $txRef,
                (string) $request->query('payment_type', ''),
                $request->query('user_id') ? (int) $request->query('user_id') : null,
                $verifiedAmount,
                $request->query('combined_order_id'),
                $request->query('customer_package_id', $request->query('package_id')),
                (string) $request->query('payment_details', '')
            );

            if ($result->getStatusCode() !== 200) {
                $data = $result->getData(true);
                return redirect(url("api/v2/online-pay/failed"))->with('errors', $data['message'] ?? translate('Payment Failed'));
            }

            return redirect(url("api/v2/online-pay/done"));
        } catch (\Exception $e) {
            return redirect(url("api/v2/online-pay/failed"))->with('errors', $e->getMessage());
        }
    }

    public function paymentFailed()
    {
        return $this->failed(session('errors'));
    }

    function paymentDone()
    {
        return $this->success("Payment Done");
    }
}
