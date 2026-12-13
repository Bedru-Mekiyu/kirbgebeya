<?php

namespace Tests\Feature;

use App\Models\CombinedOrder;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class ProductionReadinessAndSecurityHardeningTest extends TestCase
{
    use \Tests\Feature\Concerns\SwitchesOnPaymentGateways;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
        $this->switchOnPaymentGateways();
    }

    /** The add-on routes are closed unless it is installed; the transaction rolls this back. */
    private function activateAddon(string $identifier): void
    {
        \Illuminate\Support\Facades\DB::table('addons')->updateOrInsert(
            ['unique_identifier' => $identifier],
            ['name' => $identifier, 'activated' => 1]
        );
        \Illuminate\Support\Facades\Cache::forget('addons_map_v1');
        app()->forgetInstance('kirb_addons_map');
    }

    public function test_guest_and_other_customer_cannot_submit_offline_payment_for_foreign_order()
    {
        $this->activateAddon('offline_payment');

        $victimOrder = Order::firstOrFail();
        $originalStatus = $victimOrder->payment_status;
        $originalManualData = $victimOrder->manual_payment_data;

        // 1. Unauthenticated web submission must redirect to login and not mutate order
        $this->post('/purchase_history/make_payment/submit', [
            'order_id' => $victimOrder->id,
            'name' => 'Attacker',
            'amount' => 1,
            'trx_id' => 'FAKE-TRX-1',
            'payment_option' => 'bank_payment',
        ])->assertRedirect(route('user.login'));

        $victimOrder->refresh();
        $this->assertSame($originalStatus, $victimOrder->payment_status);
        $this->assertSame($originalManualData, $victimOrder->manual_payment_data);

        // 2. Unauthenticated offline package payment must redirect to login (not 500)
        $this->post('/offline-customer-package-paymnet', [
            'package_id' => 1,
            'payment_option' => 'bank',
            'trx_id' => 'FAKE',
        ])->assertRedirect(route('user.login'));

        // 3. API v2 offline payment submit must require auth before any session login
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/offline/payment/submit', [
                'order_id' => $victimOrder->id,
                'name' => 'Attacker',
                'amount' => 1,
                'trx_id' => 'FAKE-TRX-3',
                'payment_option' => 'bank_payment',
            ])->assertStatus(401);

        // 4. Another authenticated customer must get 403 on web offline payment
        $attacker = User::where('user_type', 'customer')
            ->where('id', '!=', $victimOrder->user_id)
            ->firstOrFail();

        $this->actingAs($attacker)
            ->post('/purchase_history/make_payment/submit', [
                'order_id' => $victimOrder->id,
                'name' => 'Attacker',
                'amount' => 1,
                'trx_id' => 'FAKE-TRX-2',
                'payment_option' => 'bank_payment',
            ])->assertStatus(403);

        $victimOrder->refresh();
        $this->assertSame($originalStatus, $victimOrder->payment_status);

        // 5. Authenticated API v2 attacker must get 403 on foreign order and 404 on missing order
        Sanctum::actingAs($attacker);
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/offline/payment/submit', [
                'order_id' => $victimOrder->id,
                'name' => 'Attacker',
                'amount' => 1,
                'trx_id' => 'FAKE-TRX-4',
                'payment_option' => 'bank_payment',
            ])->assertStatus(403);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/offline/payment/submit', [
                'order_id' => 999999999,
                'name' => 'Attacker',
                'amount' => 1,
                'trx_id' => 'FAKE-TRX-5',
                'payment_option' => 'bank_payment',
            ])->assertStatus(404);
    }

    public function test_api_v2_refund_request_send_guards_missing_and_foreign_order_detail()
    {
        $otherDetail = OrderDetail::with('order')->whereHas('order')->firstOrFail();
        $attacker = User::where('user_type', 'customer')
            ->where('id', '!=', $otherDetail->order->user_id)
            ->firstOrFail();

        Sanctum::actingAs($attacker);

        // Missing order detail must return 404 instead of crashing on null
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/refund-request/send', [
                'id' => 999999999,
                'reason' => 'Not found test',
            ])->assertStatus(404);

        // Foreign order detail must be rejected with 403
        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/refund-request/send', [
                'id' => $otherDetail->id,
                'reason' => 'IDOR attempt',
            ])->assertStatus(403);
    }

    public function test_api_v2_social_login_cannot_hijack_victim_via_provider_field()
    {
        $victim = User::where('email', 'admin@example.com')->firstOrFail();
        $victim->provider_id = 'victim-provider-123';
        $victim->save();

        $fakeSocialUser = (object) [
            'id' => 'attacker-google-999',
            'name' => 'Attacker User',
            'email' => 'attacker-social-' . uniqid() . '@example.com',
            'token' => 'fake-oauth-token',
            'refreshToken' => null,
        ];

        $providerMock = Mockery::mock();
        $providerMock->shouldReceive('scopes')->with(['profile', 'email'])->andReturnSelf();
        $providerMock->shouldReceive('userFromToken')->with('attacker-token')->andReturn($fakeSocialUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($providerMock);

        $response = $this->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/auth/social-login', [
                'social_provider' => 'google',
                'provider' => 'victim-provider-123',
                'access_token' => 'attacker-token',
            ]);

        $response->assertStatus(200);
        $data = $response->json();
        $this->assertNotSame($victim->id, $data['user']['id'] ?? null);
    }

    public function test_api_v2_payment_callbacks_reject_unsigned_query_tampering_and_replays()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $originalBalance = (float) $customer->balance;

        // 1. Unsigned Flutterwave callback query params must be rejected (403)
        $this->get('/api/v2/flutterwave/payment/callback?status=successful&transaction_id=12345&payment_type=wallet_payment&user_id=' . $customer->id . '&amount=99999')
            ->assertStatus(403);

        // 2. Unsigned PayPal done query params must be rejected (403)
        $this->get('/api/v2/paypal/payment/done?token=FAKE_TOKEN&payment_type=wallet_payment&user_id=' . $customer->id . '&amount=99999')
            ->assertStatus(403);

        // 3. Unsigned Paytm callback query params must be rejected (403)
        $this->post('/api/v2/paytm/payment/callback?payment_type=wallet_payment&user_id=' . $customer->id . '&amount=99999')
            ->assertStatus(403);

        // 4. Unsigned Khalti success query params must be rejected (403)
        $this->get('/api/v2/khalti/payment/success?pidx=FAKE_PIDX&payment_type=wallet_payment&user_id=' . $customer->id . '&amount=99999')
            ->assertStatus(403);

        $customer->refresh();
        $this->assertSame($originalBalance, (float) $customer->balance);

        // 5. PhonePe API v2 callback must block replay of the same merchantTransactionId
        config([
            'services.phonepe.salt_key' => 'test-phonepe-salt',
            'services.phonepe.salt_index' => '1',
        ]);
        putenv('PHONEPE_SALT_KEY=test-phonepe-salt');
        $_ENV['PHONEPE_SALT_KEY'] = 'test-phonepe-salt';
        putenv('PHONEPE_SALT_INDEX=1');
        $_ENV['PHONEPE_SALT_INDEX'] = '1';

        $txId = 'wallet_payment-' . $customer->id . '-' . $customer->id . '-' . random_int(10000, 99999);
        $payload = base64_encode(json_encode([
            'code' => 'PAYMENT_SUCCESS',
            'data' => [
                'merchantId' => 'TESTMERCHANT',
                'merchantTransactionId' => $txId,
                'amount' => 15000, // 150.00
            ],
        ]));
        $xVerify = hash('sha256', $payload . 'test-phonepe-salt') . '###1';

        $this->withHeaders(['X-VERIFY' => $xVerify])
            ->postJson('/api/v2/phonepe/callbackUrl', ['response' => $payload])
            ->assertStatus(200);

        $customer->refresh();
        $this->assertEquals($originalBalance + 150.0, (float) $customer->balance);

        // Replay must be rejected with 409 and not credit wallet a second time
        $this->withHeaders(['X-VERIFY' => $xVerify])
            ->postJson('/api/v2/phonepe/callbackUrl', ['response' => $payload])
            ->assertStatus(409);

        $customer->refresh();
        $this->assertEquals($originalBalance + 150.0, (float) $customer->balance);
    }

    public function test_aamarpay_web_success_blocks_replay_of_verified_transaction()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $originalBalance = (float) $customer->balance;
        $merTxnid = 'AAMAR-REPLAY-' . uniqid();

        config([
            'services.aamarpay.store_id' => 'test-store',
            'services.aamarpay.signature_key' => 'test-sig',
        ]);

        Http::fake([
            'https://*.aamarpay.com/api/v1/trxcheck/request.php*' => Http::response([
                'pay_status' => 'Successful',
                'mer_txnid' => $merTxnid,
                'amount' => '100',
                'opt_a' => 'wallet_payment',
                'opt_b' => null,
                'opt_c' => json_encode(['payment_method' => 'aamarpay', 'amount' => 100]),
            ], 200),
        ]);

        $this->actingAs($customer)
            ->post('/aamarpay/success', ['mer_txnid' => $merTxnid])
            ->assertRedirect();

        $customer->refresh();
        $this->assertEquals($originalBalance + 100.0, (float) $customer->balance);

        // Replay of same mer_txnid must not credit wallet again
        $this->actingAs($customer)
            ->post('/aamarpay/success', ['mer_txnid' => $merTxnid])
            ->assertRedirect(route('home'));

        $customer->refresh();
        $this->assertEquals($originalBalance + 100.0, (float) $customer->balance);
    }

    public function test_config_cached_helpers_and_health_endpoint_work_without_runtime_env()
    {
        $origFs = $_ENV['FILESYSTEM_DRIVER'] ?? null;
        $origLang = $_ENV['DEFAULT_LANGUAGE'] ?? null;
        $origHttps = $_ENV['FORCE_HTTPS'] ?? null;

        putenv('FILESYSTEM_DRIVER');
        putenv('DEFAULT_LANGUAGE');
        putenv('FORCE_HTTPS');
        unset($_ENV['FILESYSTEM_DRIVER'], $_SERVER['FILESYSTEM_DRIVER']);
        unset($_ENV['DEFAULT_LANGUAGE'], $_SERVER['DEFAULT_LANGUAGE']);
        unset($_ENV['FORCE_HTTPS'], $_SERVER['FORCE_HTTPS']);

        try {
            config([
                'filesystems.default' => 'local',
                'app.default_language' => 'en',
                'app.force_https' => 'Off',
            ]);

            $this->assertSame(getBaseURL() . 'public/', getFileBaseURL());
            $this->assertSame('en', default_language());

            $this->get('/health')
                ->assertStatus(200)
                ->assertJson(['status' => 'ok', 'database' => 'ok']);
        } finally {
            if ($origFs !== null) {
                putenv("FILESYSTEM_DRIVER={$origFs}");
                $_ENV['FILESYSTEM_DRIVER'] = $origFs;
            }
            if ($origLang !== null) {
                putenv("DEFAULT_LANGUAGE={$origLang}");
                $_ENV['DEFAULT_LANGUAGE'] = $origLang;
            }
            if ($origHttps !== null) {
                putenv("FORCE_HTTPS={$origHttps}");
                $_ENV['FORCE_HTTPS'] = $origHttps;
            }
        }
    }

    public function test_admin_dashboard_interval_type_blocks_sqli_and_non_string_input()
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        foreach ([
            'dashboard.top_category_products_section',
            'dashboard.top_brands_products_section',
            'dashboard.top_sellers_products_section',
            'dashboard.inhouse_top_categories',
            'dashboard.inhouse_top_brands',
        ] as $routeName) {
            $this->actingAs($admin)
                ->post(route($routeName), ['interval_type' => 'DAY) OR 1=1 -- '])
                ->assertStatus(200);

            $this->actingAs($admin)
                ->post(route($routeName), ['interval_type' => ['day']])
                ->assertStatus(200);
        }
    }

    public function test_admin_delivery_boys_index_handles_missing_delivery_boys_table()
    {
        $this->activateAddon('delivery_boy');

        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin/delivery-boys')
            ->assertStatus(200);
    }

    public function test_security_headers_are_applied_to_responses()
    {
        $response = $this->get('/health');

        $response->assertStatus(200)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertNotEmpty($response->headers->get('Permissions-Policy'));
    }

    public function test_runtime_code_has_no_uncommented_env_calls_and_sms_adapters_enforce_tls()
    {
        $files = array_merge(
            glob(app_path('Services/OTP/*.php')) ?: [],
            [app_path('Utility/SendSMSUtility.php')],
            glob(app_path('Mail/*.php')) ?: [],
            glob(app_path('Notifications/*.php')) ?: []
        );

        foreach ($files as $file) {
            $contents = file_get_contents($file);
            $this->assertIsString($contents);

            foreach (explode("\n", $contents) as $line) {
                $trimmed = ltrim($line);
                if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*')) {
                    continue;
                }
                $this->assertDoesNotMatchRegularExpression('/\benv\s*\(/', $line, "Unexpected env() call in {$file}");
            }

            $this->assertDoesNotMatchRegularExpression(
                '/CURLOPT_SSL_VERIFYPEER\s*(?:,|=>)\s*(?:false|0)\b/i',
                $contents,
                "Disabled SSL peer verification in {$file}"
            );
            $this->assertDoesNotMatchRegularExpression(
                '/CURLOPT_SSL_VERIFYHOST\s*(?:,|=>)\s*0\b/i',
                $contents,
                "Disabled SSL host verification in {$file}"
            );
        }
    }

    public function test_kirb_overwrite_env_file_updates_and_sanitizes_without_runtime_env()
    {
        $tmpEnv = tempnam(sys_get_temp_dir(), 'kirb_env_');
        $this->assertNotFalse($tmpEnv);
        file_put_contents($tmpEnv, "APP_NAME=OldName\nFORCE_HTTPS=\"Off\"\n");

        try {
            kirb_overwrite_env_file('APP_NAME', "Kirb Gebeya\r\nINJECTED=1", $tmpEnv);
            kirb_overwrite_env_file('NEW_SETTING', 'enabled', $tmpEnv);

            $updated = file_get_contents($tmpEnv);
            $this->assertStringContainsString('APP_NAME="Kirb GebeyaINJECTED=1"', $updated);
            $this->assertStringContainsString('FORCE_HTTPS="Off"', $updated);
            $this->assertStringContainsString('NEW_SETTING="enabled"', $updated);
            $this->assertStringNotContainsString("\nINJECTED=1", $updated);
        } finally {
            @unlink($tmpEnv);
        }
    }

    public function test_api_subcategory_and_payhere_routes_resolve_valid_controller_methods()
    {
        config(['app.system_key' => 'test-system-key']);
        $categoryId = \App\Models\Category::query()->value('id') ?? 1;

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/products/sub-category/' . $categoryId)
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->withHeaders(['System-Key' => 'test-system-key'])
            ->getJson('/api/v2/products/sub-sub-category/' . $categoryId)
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $router = app('router')->getRoutes();
        foreach (['payhere.checkout.cancel', 'payhere.customer_package.testing'] as $name) {
            $route = $router->getByName($name);
            $this->assertNotNull($route, "Route {$name} should exist");
            [$cls, $method] = explode('@', $route->getAction('controller'), 2);
            $this->assertTrue(method_exists($cls, $method), "{$cls}::{$method} should exist");
        }
    }
}
