<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A payment gateway the shop has not switched on must not accept callbacks. */
class DisabledGatewayTest extends TestCase
{
    use DatabaseTransactions;

    private function gateway(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        Cache::forget('business_settings');
    }

    /** @return \Illuminate\Routing\Route[] every route that can complete a payment */
    private function gatewayRoutes(): array
    {
        return collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => preg_match(
            '#^App\\\\Http\\\\Controllers\\\\(Payment|Api\\\\V2)\\\\(Aamarpay|Authorizenet|Bkash|Chapa|Flutterwave|Instamojo|Iyzico|Khalti|Mercadopago|Mpesa|Myfatoorah|Nagad|Ngenius|Payfast|Payhere|Payku|Paymob|Paypal|Paystack|Paytm|Phonepe|Razorpay|Sslcommerz|Stripe|Toyyibpay|Voguepay)Controller@#i',
            $route->getActionName()
        ))->all();
    }

    public function test_every_gateway_route_is_closed_while_its_gateway_is_off(): void
    {
        DB::table('business_settings')->whereIn('type', array_values(\App\Http\Middleware\EnsurePaymentGatewayIsEnabled::SETTINGS))->update(['value' => '0']);
        Cache::forget('business_settings');
        $routes = $this->gatewayRoutes();
        $this->assertGreaterThan(30, count($routes));
        $open = [];

        foreach ($routes as $route) {
            $method = in_array('GET', $route->methods(), true) ? 'get' : strtolower($route->methods()[0]);
            $url = '/' . preg_replace('/\{[^}]+\}/', '1', str_replace(['{', '?}'], ['{', '}'], $route->uri()));
            $status = $this->call(strtoupper($method), $url)->getStatusCode();
            // 401, 403 and 419 are refusals made before the gateway code runs.
            if (!in_array($status, [401, 403, 404, 419], true)) {
                $open[] = "$status $url";
            }
        }

        $this->assertSame([], $open);
    }

    public function test_an_enabled_gateway_still_answers(): void
    {
        $this->gateway('paypal_payment', '1');

        $this->assertNotSame(404, $this->get('/paypal/payment/cancel')->getStatusCode());
    }
}
