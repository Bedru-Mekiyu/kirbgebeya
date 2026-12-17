<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthVerificationSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
    }

    public function test_email_password_reset_rejects_empty_code_for_user_with_null_verification_code()
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->verification_code = null;
        $admin->save();

        $originalHash = $admin->password;

        $response = $this->post(route('password.update'), [
            'email' => 'admin@example.com',
            'code' => '',
            'password' => 'attacker123',
            'password_confirmation' => 'attacker123',
        ]);

        $response->assertStatus(200);
        $this->assertGuest();
        $admin->refresh();
        $this->assertSame($originalHash, $admin->password);
    }

    public function test_email_password_reset_succeeds_once_with_valid_code_and_clears_code()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $code = \App\Services\PasswordResetCode::issue($customer);

        $response = $this->post(route('password.update'), [
            'email' => 'customer@example.com',
            'code' => $code,
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($customer);

        $customer->refresh();
        $this->assertNull($customer->verification_code);
        $this->assertTrue(Hash::check('newpass123', $customer->password));

        // Replay attempt with same code must fail
        auth()->logout();
        $replay = $this->post(route('password.update'), [
            'email' => 'customer@example.com',
            'code' => $code,
            'password' => 'otherpass123',
            'password_confirmation' => 'otherpass123',
        ]);
        $replay->assertStatus(200);
        $this->assertGuest();
        $customer->refresh();
        $this->assertTrue(Hash::check('newpass123', $customer->password));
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

    public function test_phone_password_reset_rejects_empty_code_for_null_verification_code()
    {
        $this->activateAddon('otp_system');

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $customer->phone = '+251911000000';
        $customer->verification_code = null;
        $customer->save();

        $originalHash = $customer->password;

        $response = $this->post(route('password.update.phone'), [
            'country_code' => '251',
            'phone' => '911000000',
            'code' => '',
            'password' => 'attacker123',
            'password_confirmation' => 'attacker123',
        ]);

        $response->assertStatus(200);
        $this->assertGuest();
        $customer->refresh();
        $this->assertSame($originalHash, $customer->password);
    }

    public function test_api_confirm_reset_rejects_empty_verification_code()
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->verification_code = null;
        $admin->save();

        $originalHash = $admin->password;

        $response = $this->withHeaders([
            'System-Key' => 'test-system-key',
        ])->postJson('/api/v2/auth/password/confirm_reset', [
            'verification_code' => '',
            'password' => 'attacker123',
        ]);

        $response->assertStatus(422)
            ->assertJson(['result' => false]);

        $admin->refresh();
        $this->assertSame($originalHash, $admin->password);
    }

    public function test_email_change_callback_rejects_empty_code_when_user_has_null_token()
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $admin->new_email_verificiation_code = null;
        $admin->save();

        $response = $this->get('/email-change/callback?new_email_verificiation_code=&email=attacker@evil.test');

        $response->assertRedirect(route('dashboard'));
        $this->assertGuest();
        $admin->refresh();
        $this->assertSame('admin@example.com', $admin->email);
    }

    public function test_verification_confirmation_handles_invalid_code_without_500_and_clears_used_code()
    {
        $invalid = $this->get('/verification-confirmation/nonexistent-code-123');
        $invalid->assertRedirect(route('user.login'));
        $this->assertGuest();

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $customer->verification_code = 'valid-verify-token-999';
        $customer->email_verified_at = null;
        $customer->save();

        $valid = $this->get('/verification-confirmation/valid-verify-token-999');
        $valid->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($customer);

        $customer->refresh();
        $this->assertNull($customer->verification_code);

        // Replay must fail and not authenticate
        auth()->logout();
        $replay = $this->get('/verification-confirmation/valid-verify-token-999');
        $replay->assertRedirect(route('user.login'));
        $this->assertGuest();
    }

    public function test_api_confirm_code_rejects_empty_code_when_user_verification_code_is_null()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $customer->verification_code = null;
        $customer->email_verified_at = null;
        $customer->save();

        Sanctum::actingAs($customer);

        $response = $this->withHeaders([
            'System-Key' => 'test-system-key',
        ])->postJson('/api/v2/auth/confirm_code', [
            'verification_code' => '',
        ]);

        $response->assertStatus(200)
            ->assertJson(['result' => false]);

        $customer->refresh();
        $this->assertNull($customer->email_verified_at);
    }

    public function test_demo_routes_require_authenticated_admin()
    {
        $this->post('/convert_assets')->assertRedirect(route('login'));
        $this->post('/insert_product_variant_forcefully')->assertRedirect(route('login'));

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $this->actingAs($customer)->post('/convert_assets')->assertStatus(404);
    }

    public function test_aiz_uploader_routes_require_authentication_and_scope_preview()
    {
        $this->postJson('/aiz-uploader/upload')->assertStatus(401);
        $this->getJson('/aiz-uploader/get-uploaded-files')->assertStatus(401);
        $this->postJson('/aiz-uploader/get_file_by_ids', ['ids' => '50'])->assertStatus(401);

        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $res = $this->actingAs($customer)->postJson('/aiz-uploader/get_file_by_ids', ['ids' => '50']);
        $res->assertStatus(200)->assertExactJson([]);
    }
}
