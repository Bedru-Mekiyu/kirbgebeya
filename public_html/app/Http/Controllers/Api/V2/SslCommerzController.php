<?php


namespace App\Http\Controllers\Api\V2;


use App\Models\BusinessSetting;
use App\Http\Controllers\SSLCommerz;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\SellerPackage;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;

class SslCommerzController extends Controller
{
    public $sslc_submit_url;
    public $sslc_validation_url;
    public $sslc_mode;
    public $sslc_data;
    public $store_id;
    public $store_pass;
    public $error = '';

    private bool $configured = false;

    private function ensureConfigured(): void
    {
        if ($this->configured) {
            return;
        }

        $sandboxSetting = BusinessSetting::where('type', 'sslcommerz_sandbox')->first();
        if ($sandboxSetting && (int) $sandboxSetting->value === 1) {
            $this->setSSLCommerzMode(true);
        } else {
            $this->setSSLCommerzMode(false);
        }

        $this->store_id = (string) config('services.sslcommerz.store_id', '');
        $this->store_pass = (string) config('services.sslcommerz.store_pass', '');

        $this->sslc_submit_url = "https://" . $this->sslc_mode . ".sslcommerz.com/gwprocess/v3/api.php";
        $this->sslc_validation_url = "https://" . $this->sslc_mode . ".sslcommerz.com/validator/api/validationserverAPI.php";
        $this->configured = true;
    }

    public function begin(Request $request)
    {
        $this->ensureConfigured();
        $payment_type = $request->payment_type;
        $combined_order_id = $request->combined_order_id;
        $amount = (float) $request->amount;
        $user_id = $request->user_id;

        $post_data = array();
        $post_data['total_amount'] = $amount;
        $post_data['currency'] = "BDT";

        if ($payment_type == "cart_payment") {
            $post_data['tran_id'] = 'AIZ-' . $combined_order_id . '-' . date('Ymd');
        } else if (in_array($payment_type, ["wallet_payment", "seller_package_payment", "customer_package_payment"], true)) {
            $post_data['tran_id'] = 'AIZ-' . $user_id . '-' . date('Ymd');
        }

        $post_data['value_a'] = $user_id;
        $post_data['value_b'] = $combined_order_id;
        $post_data['value_c'] = $payment_type;
        $post_data['value_d'] = $amount;

        if ($payment_type == "cart_payment") {
            $combined_order = CombinedOrder::findOrFail($combined_order_id);
            $post_data['total_amount'] = $combined_order->grand_total;
            $post_data['value_d'] = $combined_order->grand_total;
        } else if ($payment_type == "wallet_payment") {
            $post_data['value_b'] = 'sslcommerz';
        } else if ($payment_type == "seller_package_payment") {
            $sellerPackage = SellerPackage::findOrFail($request->package_id);
            $post_data['total_amount'] = $sellerPackage->amount;
            $post_data['value_b'] = $sellerPackage->id;
            $post_data['value_d'] = $sellerPackage->amount;
        } else if ($payment_type == "customer_package_payment") {
            $customerPackage = CustomerPackage::findOrFail($request->package_id);
            $post_data['total_amount'] = $customerPackage->amount;
            $post_data['value_b'] = $customerPackage->id;
            $post_data['value_d'] = $customerPackage->amount;
        }

        # CUSTOMER INFORMATION
        $post_data['cus_name'] = "Customer Name";
        $post_data['cus_add1'] = "Customer Address";
        $post_data['cus_city'] = "Customer City";
        $post_data['cus_postcode'] = "1234";
        $post_data['cus_country'] = "Bangladesh";
        $post_data['cus_phone'] = "123456123";
        $post_data['cus_email'] = "some@mail.com";

        $post_data['success_url'] = url("api/v2/sslcommerz/success");
        $post_data['fail_url'] = url("api/v2/sslcommerz/fail");
        $post_data['cancel_url'] = url("api/v2/sslcommerz/cancel");

        return $this->initiate($post_data);
    }

    public function payment_success(Request $request)
    {
        $sslc = new SSLCommerz();
        $verified = $sslc->verifyCallback($request->all());
        if ($verified === null) {
            return response()->json([
                'result' => false,
                'message' => translate('Payment Failed')
            ], 400);
        }

        $valId = (string) ($verified->val_id ?? '');
        if ($sslc->hasProcessedValId($valId)) {
            return response()->json([
                'result' => false,
                'message' => translate('Payment already processed')
            ], 409);
        }

        $paymentType = (string) ($verified->value_c ?? '');
        $userId = $verified->value_a ?? null;
        $valueB = $verified->value_b ?? null;
        $paidAmount = strtoupper((string) ($verified->currency_type ?? 'BDT')) === 'BDT'
            ? (float) ($verified->amount ?? 0)
            : (float) ($verified->currency_amount ?? $verified->amount ?? 0);
        $payment = json_encode($verified);

        try {
            if ($paymentType === 'cart_payment' && $valueB) {
                $combinedOrder = CombinedOrder::find($valueB);
                if (!$combinedOrder || $paidAmount + 0.01 < (float) $combinedOrder->grand_total) {
                    return response()->json(['result' => false, 'message' => translate('Payment Failed')], 400);
                }
                $sslc->markValIdProcessed($valId);
                checkout_done($combinedOrder->id, $payment);
                return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
            }

            $user = $userId ? User::find($userId) : null;
            if (!$user) {
                return response()->json(['result' => false, 'message' => translate('Payment Failed')], 400);
            }

            if ($paymentType === 'wallet_payment') {
                if ($paidAmount <= 0) {
                    return response()->json(['result' => false, 'message' => translate('Payment Failed')], 400);
                }
                $sslc->markValIdProcessed($valId);
                wallet_payment_done($user->id, $paidAmount, 'SslCommerz', $payment);
                return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
            }

            if ($paymentType === 'seller_package_payment' && $valueB) {
                $package = SellerPackage::find($valueB);
                if (!$package || !$user->shop || $paidAmount + 0.01 < (float) $package->amount) {
                    return response()->json(['result' => false, 'message' => translate('Payment Failed')], 400);
                }
                $sslc->markValIdProcessed($valId);
                seller_purchase_payment_done($user->id, $package->id, $paidAmount, 'SslCommerz', $payment);
                return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
            }

            if ($paymentType === 'customer_package_payment' && $valueB) {
                $package = CustomerPackage::find($valueB);
                if (!$package || $paidAmount + 0.01 < (float) $package->amount) {
                    return response()->json(['result' => false, 'message' => translate('Payment Failed')], 400);
                }
                $sslc->markValIdProcessed($valId);
                customer_purchase_payment_done($user->id, $package->id);
                return response()->json(['result' => true, 'message' => translate("Payment is successful")]);
            }
        } catch (\Exception $e) {
            return response()->json(['result' => false, 'message' => translate('Payment Failed')], 500);
        }

        return response()->json([
            'result' => false,
            'message' => translate('Payment Failed')
        ], 400);
    }

    public function payment_process(Request $request)
    {
    }

    public function payment_fail(Request $request)
    {
        return response()->json([
            'result' => false,
            'message' => translate('Payment Failed')
        ]);
    }

    public function payment_cancel(Request $request)
    {
        return response()->json([
            'result' => false,
            'message' => translate('Payment Cancelled')
        ]);
    }


    public function initiate($post_data)
    {
        $this->ensureConfigured();
        /*return response()->json([
            'post_data' => json_encode($post_data),
            'result' => false,
            'url' => '',
            'message' => "gg",
        ]);*/

        if ($post_data != '' && is_array($post_data)) {

            $post_data['store_id'] = $this->store_id;
            $post_data['store_passwd'] = $this->store_pass;

            $load_sslc = $this->sendRequest($post_data);

            if ($load_sslc) {
                if (isset($this->sslc_data['status']) && $this->sslc_data['status'] == 'SUCCESS') {
                    if (isset($this->sslc_data['GatewayPageURL']) && $this->sslc_data['GatewayPageURL'] != '') {

                        return response()->json([
                            'result' => true,
                            'url' =>  $this->sslc_data['GatewayPageURL'],
                            'message' => 'Redirect Url is found'
                        ]);
                    } else {
                        return response()->json([
                            'result' => false,
                            'url' => '',
                            'message' => 'No redirect URL found!'
                        ]);
                    }
                } else {

                    return response()->json([
                        'result' => false,
                        'url' => '',
                        'message' => "Invalid Credential!",
                    ]);
                }
            } else {

                return response()->json([
                    'result' => false,
                    'url' => '',
                    'message' => "Connectivity Issue. Please contact your sslcommerz manager",
                ]);
            }
        } else {

            return response()->json([
                'result' => false,
                'url' => '',
                'message' => "Please provide a valid information list about transaction with transaction id, amount, success url, fail url, cancel url, store id and pass at least",
            ]);
        }
    }


    # SEND CURL REQUEST
    public function sendRequest($data)
    {


        $handle = curl_init();
        curl_setopt($handle, CURLOPT_URL, $this->sslc_submit_url);
        curl_setopt($handle, CURLOPT_POST, 1);
        curl_setopt($handle, CURLOPT_POSTFIELDS, $data);
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);

        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, true);


        $content = curl_exec($handle);

        $code = curl_getinfo($handle, CURLINFO_HTTP_CODE);

        if ($code == 200 && !(curl_errno($handle))) {
            curl_close($handle);
            $sslcommerzResponse = $content;

            # PARSE THE JSON RESPONSE
            $this->sslc_data = json_decode($sslcommerzResponse, true);

            return $this;
        } else {
            curl_close($handle);
            $msg = "FAILED TO CONNECT WITH SSLCOMMERZ API";
            $this->error = $msg;
            return false;
        }
    }

    # SET SSLCOMMERZ PAYMENT MODE - LIVE OR TEST
    public function setSSLCommerzMode($test)
    {
        if ($test) {
            $this->sslc_mode = "sandbox";
        } else {
            $this->sslc_mode = "securepay";
        }
    }

    # VALIDATE SSLCOMMERZ TRANSACTION
    public function sslcommerz_validate($merchant_trans_id, $merchant_trans_amount, $merchant_trans_currency, $post_data)
    {
        $sslc = new SSLCommerz();
        $valid = $sslc->orderValidate($merchant_trans_id, $merchant_trans_amount, $merchant_trans_currency, $post_data);
        $this->sslc_data = $sslc->getResultData();
        $this->error = $sslc->error;

        return $valid;
    }

    # FUNCTION TO GET IMAGES FROM WEB
    public function _get_image($gw = "", $source = array())
    {
        $logo = "";
        if (!empty($source) && isset($source['desc'])) {

            foreach ($source['desc'] as $key => $volume) {

                if (isset($volume['gw']) && $volume['gw'] == $gw) {

                    if (isset($volume['logo'])) {
                        $logo = str_replace("/gw/", "/gw1/", $volume['logo']);
                        break;
                    }
                }
            }
            return $logo;
        } else {
            return "";
        }
    }

    public function getResultData()
    {
        return $this->sslc_data;
    }
}
