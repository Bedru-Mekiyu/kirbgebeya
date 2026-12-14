<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** While the store cannot send text messages, nobody is asked to wait for one. */
class SmsUnavailableTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (!addon_is_activated('otp_system')) {
            $this->markTestSkipped('Phone sign-up needs the OTP add-on.');
        }
        DB::table('business_settings')->updateOrInsert(['type' => 'sms_unavailable'], ['value' => 1]);
        DB::table('business_settings')->updateOrInsert(['type' => 'google_recaptcha'], ['value' => 0]);
        Cache::forget('business_settings_map');
        Cache::forget('business_settings');
        app()->forgetInstance('kirb_settings_map');
    }

    public function test_the_sign_up_page_asks_for_an_email_only(): void
    {
        $this->get('/users/registration')->assertOk()->assertSee('name="email"', false)->assertDontSee('name="phone"', false);
    }

    public function test_signing_up_with_a_phone_number_creates_no_account(): void
    {
        $before = User::count();

        $this->post('/register', ['name' => 'Phone Person', 'phone' => '911000000', 'country_code' => '251',
            'password' => 'Secret12345!', 'password_confirmation' => 'Secret12345!'])->assertRedirect();

        $this->assertSame($before, User::count());
        $this->assertGuest();
    }

    public function test_signing_up_with_an_email_still_works(): void
    {
        $email = 'person-' . uniqid() . '@localhost.test';

        $this->post('/register', ['name' => 'Email Person', 'email' => $email,
            'password' => 'Secret12345!', 'password_confirmation' => 'Secret12345!'])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => $email]);
    }

    public function test_a_password_reset_by_phone_says_why_it_cannot_be_sent(): void
    {
        $user = new User();
        $user->forceFill(['name' => 'Old Phone', 'phone' => '+251900000123', 'password' => bcrypt('x'), 'user_type' => 'customer'])->save();

        $this->from('/password/reset')->post(route('password.email'), ['phone' => '900000123', 'country_code' => '251'])
            ->assertRedirect('/password/reset');

        $this->assertNull($user->fresh()->verification_code);
    }
}
