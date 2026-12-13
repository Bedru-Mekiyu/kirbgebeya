<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Callback addresses exist for every gateway the software ships with, and several of them trust what
 * they are sent. A gateway the shop has not switched on has nothing to report, so it gets a 404.
 */
class EnsurePaymentGatewayIsEnabled
{
    /** Gateway controller name => the setting that switches the gateway on. */
    public const SETTINGS = [
        'aamarpay' => 'aamarpay', 'authorizenet' => 'authorizenet', 'bkash' => 'bkash', 'chapa' => 'chapa_payment',
        'flutterwave' => 'flutterwave', 'instamojo' => 'instamojo_payment', 'iyzico' => 'iyzico', 'khalti' => 'khalti_payment',
        'mercadopago' => 'mercadopago_payment', 'mpesa' => 'mpesa', 'myfatoorah' => 'myfatoorah', 'nagad' => 'nagad',
        'ngenius' => 'ngenius', 'payfast' => 'payfast', 'payhere' => 'payhere', 'payku' => 'payku', 'paymob' => 'paymob_payment',
        'paypal' => 'paypal_payment', 'paystack' => 'paystack', 'paytm' => 'paytm_payment', 'phonepe' => 'phonepe_payment',
        'razorpay' => 'razorpay', 'sslcommerz' => 'sslcommerz_payment', 'stripe' => 'stripe_payment',
        'toyyibpay' => 'toyyibpay_payment', 'voguepay' => 'voguepay',
    ];

    public function handle(Request $request, Closure $next)
    {
        $action = optional($request->route())->getActionName();

        if ($action && preg_match('#^App\\\\Http\\\\Controllers\\\\(?:Payment|Api\\\\V2)\\\\(\w+)Controller@#', $action, $found)) {
            $setting = self::SETTINGS[strtolower($found[1])] ?? null;
            abort_if($setting !== null && get_setting($setting) != 1, 404);
        }

        return $next($request);
    }
}
