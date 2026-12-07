<?php


namespace App\Http\Controllers\Api\V2;

use App\Models\CombinedOrder;
use App\Models\User;
use App\Models\Wallet;
use App\Utility\PaymentVerificationUtility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class BkashController extends Controller
{
    private ?string $base_url = null;

    private function baseUrl(): string
    {
        if ($this->base_url === null) {
            $this->base_url = get_setting('bkash_sandbox', 1)
                ? "https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/"
                : "https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/";
        }
        return $this->base_url;
    }

    public function begin(Request $request)
    {

        $payment_type = $request->payment_type;
        $combined_order_id = $request->combined_order_id;
        $amount = $request->amount;
        $user_id = $request->user_id;

        try {
            $token = $this->getToken();

            if ($payment_type == 'cart_payment') {
                $combined_order = CombinedOrder::find($combined_order_id);
                $amount = $combined_order->grand_total;
            }
            if (
                $payment_type == 'wallet_payment' ||
                $payment_type == 'seller_package_payment' ||
                $payment_type == 'customer_package_payment'
            ) {
                $amount = $request->amount;
            }

            return response()->json([
                'token' => $token,
                'result' => true,
                'url' => route('api.bkash.webpage', ["token" => $token, "amount" => $amount]),
                'message' => translate('Payment page is found')
            ]);
        } catch (\Exception $exception) {
            return response()->json([
                'token' => '',
                'result' => false,
                'url' => '',
                'message' => $exception->getMessage()
            ]);
        }
    }

    public function webpage($token, $amount)
    {
        return view('frontend.payment.bkash_app', compact('token', 'amount'));
    }

    public function checkout($token, $amount)
    {
        $auth = $token;

        $callbackURL = route('home');
        $requestbody = array(
            'mode' => '0011',
            'payerReference' => ' ',
            'callbackURL' => route('api.bkash.callback'),
            'amount' => $amount,
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => "Inv" . Date('YmdH') . rand(1000, 10000)
        );
        $requestbodyJson = json_encode($requestbody);

        $header = array(
            'Content-Type:application/json',
            'Authorization:' . $auth,
            'X-APP-Key:' . config('services.bkash.app_key')
        );

        $url = curl_init($this->baseUrl() . 'checkout/create');
        curl_setopt($url, CURLOPT_HTTPHEADER, $header);
        curl_setopt($url, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($url, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($url, CURLOPT_POSTFIELDS, $requestbodyJson);
        curl_setopt($url, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($url, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        $resultdata = curl_exec($url);
        curl_close($url);

        return redirect(json_decode($resultdata)->bkashURL);
    }

    public function callback(Request $request)
    {
        $allRequest = $request->all();
        if (isset($allRequest['status']) && $allRequest['status'] == 'failure') {
            return $this->failed("Payment Failed");
        } else if (isset($allRequest['status']) && $allRequest['status'] == 'cancel') {
            return $this->failed("Payment Cancelled");
        } else {
            return response()->json([
                "result" => true,
                "paymentID" => $allRequest['paymentID']
            ]);
        }
    }



    public function payment_success(Request $request)
    {
        return $this->verifyAndSettle($request, true);
    }

    public function getToken()
    {
        $request_data = array('app_key' => config('services.bkash.app_key'), 'app_secret' => config('services.bkash.app_secret'));
        $request_data_json = json_encode($request_data);

        $header = array(
            'Content-Type:application/json',
            'username:' . config('services.bkash.username'),
            'password:' . config('services.bkash.password')
        );

        $url = curl_init($this->baseUrl() . 'checkout/token/grant');
        curl_setopt($url, CURLOPT_HTTPHEADER, $header);
        curl_setopt($url, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($url, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($url, CURLOPT_POSTFIELDS, $request_data_json);
        curl_setopt($url, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($url, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);

        $resultdata = curl_exec($url);
        curl_close($url);

        $token = json_decode($resultdata)->id_token;
        return $token;
    }

    public function execute($token, $paymentID)
    {
        $appKey = trim((string) config('services.bkash.app_key', ''));
        if ($appKey === '' || !$token || !$paymentID) {
            return '';
        }

        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'Authorization' => (string) $token,
                    'X-APP-Key' => $appKey,
                ])
                ->acceptJson()
                ->post($this->baseUrl() . 'checkout/execute', [
                    'paymentID' => (string) $paymentID,
                ]);

            return $response->body();
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function query($token, $paymentID)
    {
        $appKey = trim((string) config('services.bkash.app_key', ''));
        if ($appKey === '' || !$token || !$paymentID) {
            return '';
        }

        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'Authorization' => (string) $token,
                    'X-APP-Key' => $appKey,
                ])
                ->acceptJson()
                ->post($this->baseUrl() . 'checkout/payment/status', [
                    'paymentID' => (string) $paymentID,
                ]);

            return $response->body();
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function process(Request $request)
    {
        return $this->verifyAndSettle($request, false);
    }

    private function verifyAndSettle(Request $request, bool $executeFirst)
    {
        $appKey = trim((string) config('services.bkash.app_key', ''));
        $token = trim((string) $request->input('token', ''));
        $paymentId = trim((string) $request->input('payment_id', ''));

        if ($appKey === '' || $token === '' || $paymentId === '') {
            return response()->json(['result' => false, 'message' => translate("Payment verification failed")], 400);
        }

        $raw = $executeFirst ? $this->execute($token, $paymentId) : $this->query($token, $paymentId);
        $data = json_decode((string) $raw, true);

        if ($executeFirst && (!is_array($data) || array_key_exists('statusMessage', $data))) {
            $raw = $this->query($token, $paymentId);
            $data = json_decode((string) $raw, true);
        }

        if (
            !is_array($data) ||
            ($data['statusCode'] ?? null) !== '0000' ||
            ($data['transactionStatus'] ?? null) !== 'Completed' ||
            (string) ($data['paymentID'] ?? '') !== $paymentId
        ) {
            $message = is_array($data) && !empty($data['statusMessage'])
                ? $data['statusMessage']
                : translate('Payment verification failed');
            return response()->json(['result' => false, 'message' => $message], 400);
        }

        $verifiedAmount = (float) ($data['amount'] ?? 0);
        $verifier = app(PaymentVerificationUtility::class);

        return $verifier->settleVerifiedApiPayment(
            'Bkash',
            'bkash:' . $paymentId,
            $paymentId,
            (string) $request->payment_type,
            $request->user_id ? (int) $request->user_id : null,
            $verifiedAmount,
            $request->combined_order_id,
            $request->package_id,
            json_encode($data)
        );
    }

    // public function payment_success(Request $request)
    // {
    //     return response()->json([
    //         'result' => true,
    //         'message' => translate('Payment Success'),
    //         'payment_details' => $request->payment_details
    //     ]);
    // }

    public function fail(Request $request)
    {
        return response()->json([
            'result' => false,
            'message' => translate('Payment Failed'),
            'payment_details' => $request->payment_details
        ]);
    }
}
