<?php

namespace Tests\Feature;

use App\Mail\SecondEmailVerifyMailManager;
use App\Models\User;
use App\Notifications\AppEmailVerificationNotification;
use App\Services\PasswordResetCode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** KG-02 of the audit of 2026-12-17: reset codes expire, die after five wrong tries and never log anyone in by link. */
class PasswordResetCodeTest extends TestCase
{
    use DatabaseTransactions;

    private const API = ['System-Key' => 'test-system-key'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
        Mail::fake();
        Notification::fake();
    }

    private function user(array $with = []): User
    {
        $user = User::create(['name' => 'Audit user', 'email' => 'audit-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill($with + ['user_type' => 'customer', 'email_verified_at' => now()])->save();

        return $user->fresh();
    }

    private function hasPassword(User $user, string $password): bool
    {
        return Hash::check($password, $user->fresh()->password);
    }

    /** Asks for a reset on the website and returns the code that was mailed. */
    private function requestCode(User $user): ?string
    {
        $code = null;
        Mail::fake();
        $this->post(route('password.email'), ['email' => $user->email])->assertOk();
        Mail::assertQueued(SecondEmailVerifyMailManager::class, function ($mail) use (&$code) {
            $code = preg_match('/\b(\d{6})\b/', $mail->array['content'], $m) ? $m[1] : null;

            return true;
        });

        return $code;
    }

    private function resetOnWebsite(User $user, string $code, string $password = 'NewSecret1!')
    {
        $response = $this->post(route('password.update'), ['email' => $user->email, 'code' => $code, 'password' => $password, 'password_confirmation' => $password]);
        auth()->logout();

        return $response;
    }

    private function resetInTheApp(User $user, string $code, string $password = 'NewSecret1!', array $headers = [])
    {
        return $this->withHeaders(self::API + $headers)->postJson('/api/v2/auth/password/confirm_reset',
            ['email_or_phone' => $user->email, 'verification_code' => $code, 'password' => $password]);
    }

    private function wrong(string $code): string
    {
        return $code === '123456' ? '654321' : '123456';
    }

    public function test_a_reset_code_works_once(): void
    {
        $user = $this->user();
        $code = $this->requestCode($user);
        $this->resetOnWebsite($user, $code)->assertRedirect(route('home'));
        $this->assertTrue($this->hasPassword($user, 'NewSecret1!'));

        $this->resetOnWebsite($user, $code, 'Replayed1!');
        $this->resetInTheApp($user, $code, 'Replayed1!')->assertJson(['result' => false]);
        $this->assertTrue($this->hasPassword($user, 'NewSecret1!'));
    }

    public function test_a_reset_code_expires(): void
    {
        $user = $this->user();
        $code = $this->requestCode($user);
        $this->travel(16)->minutes();
        $this->resetOnWebsite($user, $code);
        $this->resetInTheApp($user, $code)->assertJson(['result' => false]);
        $this->assertTrue($this->hasPassword($user, 'Secret12345!'));
    }

    public function test_four_wrong_tries_leave_the_code_usable(): void
    {
        $user = $this->user();
        $code = $this->requestCode($user);
        for ($i = 0; $i < 4; $i++) {
            $this->resetOnWebsite($user, $this->wrong($code), 'Attacker1!');
        }
        $this->resetOnWebsite($user, $code);
        $this->assertTrue($this->hasPassword($user, 'NewSecret1!'));
    }

    public function test_five_wrong_tries_end_a_code_whatever_address_they_come_from(): void
    {
        $user = $this->user();
        $code = $this->requestCode($user);
        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders(['X-Forwarded-For' => "198.51.100.$i"]);
            $i % 2 ? $this->resetOnWebsite($user, $this->wrong($code), 'Attacker1!') : $this->resetInTheApp($user, $this->wrong($code), 'Attacker1!');
        }

        $this->resetOnWebsite($user, $code, 'Attacker1!');
        $this->assertTrue($this->hasPassword($user, 'Secret12345!'));

        $this->resetOnWebsite($user, $this->requestCode($user));
        $this->assertTrue($this->hasPassword($user, 'NewSecret1!'), 'a new code must work again');
    }

    public function test_a_password_that_is_refused_does_not_use_up_the_code(): void
    {
        $user = $this->user();
        $code = $this->requestCode($user);
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('password.update'), ['email' => $user->email, 'code' => $code, 'password' => 'NewSecret1!', 'password_confirmation' => 'typo']);
        }
        $this->resetOnWebsite($user, $code);
        $this->assertTrue($this->hasPassword($user, 'NewSecret1!'));
    }

    public function test_one_account_gets_a_limited_number_of_codes_an_hour(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 8; $i++) {
            $this->withHeaders(['X-Forwarded-For' => "198.51.100.$i"])->post(route('password.email'), ['email' => $user->email]);
        }
        Mail::assertQueued(SecondEmailVerifyMailManager::class, 5);

        // saving a product clears the cache, which must not reset the count
        Cache::flush();
        $this->withHeaders(self::API)->postJson('/api/v2/auth/password/forget_request', ['email_or_phone' => $user->email, 'send_code_by' => 'email'])
            ->assertJson(['result' => false]);
        Notification::assertNothingSent();

        $this->travel(61)->minutes();
        $this->assertNotNull($this->requestCode($user));
    }

    public function test_the_app_can_reset_a_password_with_the_mailed_code(): void
    {
        $user = $this->user();
        foreach (['forget_request' => 'send_code_by', 'resend_code' => 'verify_by'] as $step => $by) {
            Notification::fake();
            $this->withHeaders(self::API)->postJson("/api/v2/auth/password/$step", ['email_or_phone' => $user->email, $by => 'email'])->assertJson(['result' => true]);
            $code = null;
            Notification::assertSentTo($user, AppEmailVerificationNotification::class, function ($sent) use ($user, &$code) {
                // the queue loads the user from the database again
                $content = $sent->toMail($user->fresh())->viewData['array']['content'];
                $code = preg_match('/(\d{6})/', $content, $m) ? $m[1] : null;

                return $code !== null;
            });
            $this->resetInTheApp($user, $code, "New-$step")->assertJson(['result' => true]);
            $this->assertTrue($this->hasPassword($user, "New-$step"));
        }
    }

    public function test_a_phone_reset_uses_the_same_limits(): void
    {
        DB::table('addons')->updateOrInsert(['unique_identifier' => 'otp_system'], ['name' => 'otp', 'activated' => 1]);
        Cache::flush();
        app()->forgetInstance('kirb_addons_map');
        $user = $this->user(['phone' => '+251911' . random_int(100000, 999999)]);
        $post = fn ($code) => $this->post(route('password.update.phone'), ['country_code' => '251', 'phone' => substr($user->phone, 4), 'code' => $code,
            'password' => 'NewSecret1!', 'password_confirmation' => 'NewSecret1!']);

        $code = PasswordResetCode::issue($user);
        for ($i = 0; $i < 5; $i++) {
            $post($this->wrong($code))->assertOk();
        }
        $post($code);
        $this->assertTrue($this->hasPassword($user, 'Secret12345!'));

        $post(PasswordResetCode::issue($user))->assertRedirect(route('home'));
        $this->assertTrue($this->hasPassword($user, 'NewSecret1!'));
    }

    public function test_a_six_digit_code_never_logs_anyone_in_by_link(): void
    {
        $user = $this->user(['email_verified_at' => null, 'verification_code' => '424242']);
        $this->get(route('email.verification.confirmation', '424242'))->assertRedirect(route('user.login'));
        $this->assertGuest();

        $this->get(route('email.verification.confirmation', $this->requestCode($user)))->assertRedirect(route('user.login'));
        $this->assertGuest();
    }

    public function test_the_long_link_in_the_verification_mail_still_works(): void
    {
        $user = $this->user(['email_verified_at' => null]);
        (new \App\Notifications\EmailVerificationNotification)->toMail($user);
        $this->get(route('email.verification.confirmation', $user->fresh()->verification_code))->assertRedirect(route('dashboard'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_sign_up_code_verifies_the_account_but_does_not_reset_a_password(): void
    {
        $user = $this->user(['email_verified_at' => null, 'verification_code' => '424242']);
        $this->resetOnWebsite($user, '424242');
        $this->resetInTheApp($user, '424242')->assertJson(['result' => false]);
        $this->assertTrue($this->hasPassword($user, 'Secret12345!'));

        Sanctum::actingAs($user->fresh());
        $this->withHeaders(self::API)->postJson('/api/v2/auth/confirm_code', ['verification_code' => '424242'])->assertJson(['result' => true]);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }
}
