<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Payment\PhonepeController as WebPhonepeController;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Models\User;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use Redirect;

class PhonepeController extends Controller
{
    public function pay(Request $request)
    {
        if ($request->payment_type == 'cart_payment') {
            $combined_order = CombinedOrder::find($request->combined_order_id);
            $amount = $combined_order->grand_total;
            $merchantTransactionId = $request->payment_type . '-' . $combined_order->id . '-' . $request->user_id . '-' . rand(0, 100000);
            $merchantUserId = $request->user_id;
        } elseif ($request->payment_type == 'wallet_payment') {
            $amount = $request->amount;
            $merchantTransactionId = $request->payment_type . '-' . $request->user_id . '-' . $request->user_id . '-' . rand(0, 100000);
            $merchantUserId = $request->user_id;
        } elseif ($request->payment_type == 'seller_package_payment') {
            $package = SellerPackage::findOrFail($request->package_id);
            $amount = $package->amount;
            $merchantTransactionId = $request->payment_type . '-' . $package->id . '-' . $request->user_id . '-' . rand(0, 100000);
            $merchantUserId = $request->user_id;
        } elseif ($request->payment_type == 'customer_package_payment') {
            $package = CustomerPackage::findOrFail($request->package_id);
            $amount = $package->amount;
            $merchantTransactionId = $request->payment_type . '-' . $package->id . '-' . $request->user_id . '-' . rand(0, 100000);
            $merchantUserId = $request->user_id;
        }
        // $merchantTransactionId = "MT7850590068188104";
        $merchantId = config('services.phonepe.merchant_id') ?: env('PHONEPE_MERCHANT_ID');
        $salt_key = config('services.phonepe.salt_key') ?: env('PHONEPE_SALT_KEY');
        $salt_index = config('services.phonepe.salt_index') ?: env('PHONEPE_SALT_INDEX');


        $base_url = (get_setting('phonepe_sandbox') == 1) ? "https://api-preprod.phonepe.com/apis/pg-sandbox/pg/v1/pay" : "https://api.phonepe.com/apis/hermes/pg/v1/pay";

        $post_field = [
            'merchantId' => $merchantId,
            'merchantTransactionId' => $merchantTransactionId,
            'merchantUserId' => $merchantUserId,
            'amount' => $amount * 100,
            'redirectUrl' => route('api.phonepe.redirecturl'),
            'redirectMode' => 'POST',
            'callbackUrl' =>  route('api.phonepe.callbackUrl'),
            'mobileNumber' =>  "9999999999",
            "paymentInstrument" => [
                "type" => "PAY_PAGE"
            ],
        ];
        $payload = base64_encode(json_encode($post_field));

        $hashedkey =  hash('sha256', $payload . "/pg/v1/pay" . $salt_key) . '###' . $salt_index;
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $base_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-VERIFY: ' . $hashedkey . '',
            'accept: application/json',
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, "\n{\n  \"request\": \"$payload\"\n}\n");

        $response = curl_exec($ch);
        $res = (json_decode($response));
        // dd($res);
        return Redirect::to($res->data->instrumentResponse->redirectInfo->url);
    }

    public function phonepe_redirecturl(Request $request)
    {
        $payment_type = explode("-", $request['transactionId']);
        // auth()->login(User::findOrFail($payment_type[2]));
        // dd($payment_type[0], $payment_type[1], $request['merchantId'], $request['transactionId'], $request->all());

        if ($request['code'] == 'PAYMENT_SUCCESS') {
            return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
        }
        return response()->json(['result' => false, 'message' => translate("Payment is failed")]);
    }

    public function phonepe_callbackUrl(Request $request)
    {
        $decodded_response = WebPhonepeController::verifyAndDecodeCallback($request);
        if ($decodded_response === null) {
            return response()->json(['result' => false, 'message' => 'Invalid signature or payload'], 401);
        }

        $merchantTxId = (string) $decodded_response->data->merchantTransactionId;
        $payment_type = explode("-", $merchantTxId);
        if (count($payment_type) < 3) {
            return response()->json(['result' => false, 'message' => 'Invalid transaction reference'], 400);
        }

        $amount = ((float) ($decodded_response->data->amount ?? 0)) / 100;
        if (($decodded_response->code ?? null) == 'PAYMENT_SUCCESS') {
            $type = (string) $payment_type[0];
            $refId = $payment_type[1];
            $userId = (int) $payment_type[2];

            return app(PaymentVerificationUtility::class)->settleVerifiedApiPayment(
                'phonepe',
                'phonepe:' . $merchantTxId,
                $merchantTxId,
                $type,
                $userId > 0 ? $userId : null,
                $amount,
                $type === 'cart_payment' ? $refId : null,
                in_array($type, ['seller_package_payment', 'customer_package_payment'], true) ? $refId : null,
                json_encode($decodded_response->data)
            );
        }

        return response()->json(['result' => false, 'message' => 'Payment not successful'], 400);
    }
}
