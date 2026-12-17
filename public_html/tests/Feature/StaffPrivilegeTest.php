<?php

namespace Tests\Feature;

use App\Models\User;
use App\Utility\SettingPermissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** KG-07 of the audit of 2026-12-17: staff cannot give themselves, or each other, more than they were given. */
class StaffPrivilegeTest extends TestCase
{
    use DatabaseTransactions;

    private string $envFolder;

    protected function setUp(): void
    {
        parent::setUp();
        // a throwaway .env: nothing here may reach the real one
        $this->envFolder = storage_path('framework/testing/env-' . uniqid());
        File::ensureDirectoryExists($this->envFolder);
        File::put($this->envFolder . '/.env', "MAIL_HOST=before.test\nFACEBOOK_PAGE_ID=before\n");
        app()->useEnvironmentPath($this->envFolder);
        config(['app.demo_mode' => 'Off']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->envFolder);
        parent::tearDown();
    }

    private function env(): string
    {
        return File::get($this->envFolder . '/.env');
    }

    private function admin(): User
    {
        return User::where('user_type', 'admin')->firstOrFail();
    }

    private function role(array $permissions): Role
    {
        $role = Role::create(['name' => 'Audit ' . uniqid(), 'guard_name' => 'web']);
        foreach ($permissions as $name) {
            $role->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }

    private function staffWith(array $permissions): User
    {
        $user = User::create(['name' => 'Audit staff', 'email' => 'audit-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill(['user_type' => 'staff', 'email_verified_at' => now()])->save();
        $user->assignRole($this->role($permissions));

        return $user->fresh();
    }

    private function setting(string $type)
    {
        return DB::table('business_settings')->where('type', $type)->value('value');
    }

    public function test_staff_cannot_hand_out_super_admin_or_rights_they_do_not_have(): void
    {
        $staff = $this->staffWith(['add_staff', 'add_staff_role', 'view_all_orders']);
        $strong = $this->role(['delete_customer']);
        $equal = $this->role(['view_all_orders']);
        $super = Role::where('name', 'Super Admin')->firstOrFail();
        $add = function ($role, $expectedStatus) {
            $email = uniqid() . '@localhost.test';
            $this->post(route('staffs.store'), ['name' => 'x', 'email' => $email, 'mobile' => '1', 'password' => 'Secret12345!', 'role_id' => $role])
                ->assertStatus($expectedStatus);
            $this->assertSame($expectedStatus === 302, User::where('email', $email)->exists());

            return User::where('email', $email)->first();
        };

        $this->actingAs($staff);
        $add($super->id, 403);
        $add($strong->id, 403);
        $add(99999999, 404);
        $this->assertTrue($add($equal->id, 302)->hasRole($equal->name));

        $this->actingAs($this->admin());
        $add($super->id, 403);
        $this->assertTrue($add($strong->id, 302)->hasRole($strong->name));
    }

    public function test_the_owner_cannot_turn_staff_into_super_admin_by_editing_them(): void
    {
        $role = $this->role(['view_all_orders']);
        $user = $this->staffWith(['view_all_orders']);
        $staff = DB::table('staff')->insertGetId(['user_id' => $user->id, 'role_id' => $role->id, 'created_at' => now(), 'updated_at' => now()]);
        $form = ['name' => 'Changed', 'email' => $user->email, 'mobile' => '1', 'password' => ''];
        $this->actingAs($this->admin());

        $this->put(route('staffs.update', $staff), $form + ['role_id' => Role::where('name', 'Super Admin')->value('id')])->assertForbidden();
        $this->assertFalse($user->fresh()->hasRole('Super Admin'));
        $this->put(route('staffs.update', $staff), $form + ['role_id' => $role->id])->assertRedirect(route('staffs.index'));
        $this->assertTrue($user->fresh()->hasRole($role->name));
    }

    public function test_staff_make_roles_only_from_their_own_rights_and_cannot_edit_roles(): void
    {
        Permission::findOrCreate('delete_customer', 'web');
        $staff = $this->staffWith(['add_staff_role', 'edit_staff_role', 'view_all_orders']);
        $this->actingAs($staff);
        $name = 'Audit ' . uniqid();

        $this->post(route('roles.store'), ['name' => $name, 'permissions' => ['view_all_orders', 'delete_customer']])->assertForbidden();
        $this->assertDatabaseMissing('roles', ['name' => $name]);
        $this->post(route('roles.store'), ['name' => $name, 'permissions' => ['view_all_orders']])->assertRedirect(route('roles.index'));

        $own = $staff->roles->first();
        $this->put(route('roles.update', $own->id), ['name' => 'x', 'lang' => 'en', 'permissions' => ['delete_customer']])->assertForbidden();
        $this->assertFalse($own->fresh()->hasPermissionTo('delete_customer'));
    }

    public function test_staff_change_only_the_settings_of_their_own_pages(): void
    {
        $before = $this->setting('vendor_commission');
        $this->actingAs($this->staffWith(['facebook_chat']));
        foreach (['vendor_commission', 'VENDOR_COMMISSION', 'vendor_commission ', 'wallet_system', 'no_such_setting'] as $type) {
            $this->post(route('business_settings.update.activation'), ['type' => $type, 'value' => '0.5'])->assertForbidden();
            $this->post(route('business_settings.update'), ['types' => [$type], $type => '0.5'])->assertForbidden();
            $this->post(route('business_settings.update'), ['types' => [['en' => $type]], $type => '0.5'])->assertForbidden();
        }
        $this->post(route('env_key_update.update'), ['types' => ['MAIL_HOST'], 'MAIL_HOST' => 'evil.test'])->assertForbidden();
        $this->assertStringNotContainsString('evil.test', $this->env());
        $this->assertSame($before, $this->setting('vendor_commission'));

        $this->actingAs($this->staffWith(['header_setup']));
        $this->post(route('business_settings.update'), ['types' => ['helpline_number', 'wallet_system'], 'helpline_number' => '0999', 'wallet_system' => 7])->assertForbidden();
        $this->assertNotEquals('0999', $this->setting('helpline_number'), 'nothing is saved when one setting is refused');
        $this->post(route('business_settings.update'), ['types' => ['helpline_number', ['en' => 'header_menu_labels']], 'helpline_number' => '0911', 'header_menu_labels' => ['a']])
            ->assertRedirect();
        $this->assertSame('0911', $this->setting('helpline_number'));

        $this->actingAs($this->admin())->post(route('business_settings.update.activation'), ['type' => 'vendor_commission', 'value' => '25'])->assertOk();
        $this->assertEquals(25, $this->setting('vendor_commission'));
    }

    public function test_staff_with_the_right_permission_can_still_save_their_page(): void
    {
        $this->actingAs($this->staffWith(['smtp_settings']));
        $this->post(route('env_key_update.update'), ['types' => ['MAIL_HOST'], 'MAIL_HOST' => 'good.test'])->assertRedirect();
        $this->assertStringContainsString('good.test', $this->env());

        $this->actingAs($this->staffWith(['seller_commission_configuration']));
        $this->post(route('business_settings.vendor_commission.update'), ['types' => ['vendor_commission'], 'vendor_commission' => 15])->assertRedirect();
        $this->assertEquals(15, $this->setting('vendor_commission'));
        $this->post(route('business_settings.update.activation'), ['type' => 'category_wise_commission', 'value' => '1'])->assertOk();
    }

    public static function writers(): array
    {
        $settings = \App\Http\Controllers\BusinessSettingsController::class;

        return [
            'payment methods' => ['payment_methods_configurations', $settings, 'payment_method_update', 'PAYPAL_CLIENT_ID'],
            'analytics' => ['analytics_tools_configuration', $settings, 'google_analytics_update', 'TRACKING_ID'],
            'pixel' => ['analytics_tools_configuration', $settings, 'facebook_pixel_update', 'FACEBOOK_PIXEL_ID'],
            'recaptcha' => ['google_recaptcha_configuration', $settings, 'google_recaptcha_update', 'CAPTCHA_KEY'],
            'map' => ['google_map_setting', $settings, 'google_map_update', 'MAP_API_KEY'],
            'firebase' => ['google_firebase_setting', $settings, 'google_firebase_update', 'FCM_SERVER_KEY'],
            'chat' => ['facebook_chat', $settings, 'facebook_chat_update', 'FACEBOOK_PAGE_ID'],
            'comment' => ['facebook_comment', $settings, 'facebook_comment_update', 'FACEBOOK_APP_ID'],
            'commission' => ['seller_commission_configuration', $settings, 'vendor_commission_update', 'vendor_commission'],
            'shipping' => ['shipping_configuration', $settings, 'shipping_configuration_update', 'shipping_type'],
            'sms' => ['otp_configurations', \App\Http\Controllers\OTPController::class, 'update_credentials', 'NEXMO_KEY'],
            'paytm' => ['asian_payment_gateway_configuration', \App\Http\Controllers\Payment\PaytmController::class, 'update_credentials', 'PAYTM_MERCHANT_ID'],
            'club points' => ['club_point_configurations', \App\Http\Controllers\ClubPointController::class, 'convert_rate_store', 'club_point_convert_rate'],
            'refund time' => ['refund_request_configuration', \App\Http\Controllers\RefundRequestController::class, 'refund_time_update', 'refund_request_time'],
            'refund sticker' => ['refund_request_configuration', \App\Http\Controllers\RefundRequestController::class, 'refund_sticker_update', 'refund_sticker'],
        ];
    }

    /**
     * Called on the controller, because half of these routes exist only with an add-on.
     *
     * @dataProvider writers
     */
    public function test_every_page_that_saves_settings_saves_only_its_own(string $permission, string $controller, string $method, string $own): void
    {
        $this->actingAs($this->staffWith([$permission]));
        $send = function (string $name) use ($controller, $method) {
            $request = Request::create('/', 'POST', ['types' => [$name], 'type' => $name, $name => 'qa-value', 'value' => 'qa-value', 'logo' => 'qa-value']);
            $request->setLaravelSession(app('session.store'));
            app()->instance('request', $request);

            return app($controller)->$method($request);
        };

        foreach (['SOME_OTHER_KEY', 'wallet_system', 'MAIL_PASSWORD'] as $foreign) {
            try {
                $send($foreign);
                $this->fail("$method saved $foreign");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $this->assertStringNotContainsString('qa-value', $this->env());
            $this->assertNotSame('qa-value', $this->setting($foreign));
        }

        foreach (['google_analytics', 'facebook_pixel', 'google_recaptcha', 'google_map', 'google_firebase', 'facebook_chat', 'facebook_comment', 'shipping_type'] as $switch) {
            DB::table('business_settings')->updateOrInsert(['type' => $switch], ['value' => 0]);
        }
        $send($own);
        $this->assertTrue(str_contains($this->env(), 'qa-value') || $this->setting($own) === 'qa-value', "$method must still save $own");
    }

    /** A new field on a settings page needs a line in SettingPermissions, or staff can no longer save that page. */
    public function test_every_setting_on_the_admin_pages_has_a_permission(): void
    {
        $missing = [];
        $found = 0;
        $known = Permission::pluck('name')->all();
        foreach (File::allFiles(resource_path('views')) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (!str_ends_with($path, '.blade.php') || preg_match('#^(installation|frontend|seller)/#', $path)) {
                continue;
            }
            $html = $file->getContents();
            preg_match_all('/<input\b(?:[^>]|(?<=[-=])>)*>/', $html, $inputs);
            preg_match_all('/updateSettings\(this,\s*[\'"](\w+)[\'"]/', $html, $switches);
            $types = $switches[1];
            foreach ($inputs[0] as $input) {
                if (preg_match('/name\s*=\s*["\']types\[/', $input) && preg_match('/value\s*=\s*["\'](\w+)["\']/', $input, $m)) {
                    $types[] = $m[1];
                }
            }
            foreach ($types as $type) {
                $found++;
                if (!SettingPermissions::for($type)) {
                    $missing[] = "$path: $type";
                }
            }
        }
        $this->assertGreaterThan(250, $found);
        $this->assertSame([], $missing);
    }
}
