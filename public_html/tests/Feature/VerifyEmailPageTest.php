<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VerifyEmailPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_email_verification_page_uses_the_product_panel_when_no_image_is_chosen(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'authentication_layout_select'], ['value' => 'boxed']);
        DB::table('business_settings')->updateOrInsert(['type' => 'password_reset_page_image'], ['value' => null]);
        Cache::forget('business_settings_map');
        app()->forgetInstance('kirb_settings_map');

        $user = User::where('user_type', 'customer')->firstOrFail();
        $user->forceFill(['email_verified_at' => null])->save();

        $html = $this->actingAs($user)->get(route('verification.notice'))->assertOk()->getContent();

        $this->assertStringContainsString('class="kg-auth-panel', $html);
        $this->assertDoesNotMatchRegularExpression('/<img[^>]+src="[^"]*placeholder\.jpg/', $html);
        $this->assertStringContainsString(route('verification.resend'), $html);
        $this->assertStringContainsString(route('logout'), $html);
    }
}
