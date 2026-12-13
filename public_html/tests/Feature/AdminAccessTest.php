<?php

namespace Tests\Feature;

use App\Http\Middleware\IsAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use DatabaseTransactions;
    use StandsInForAddonLicenceCheck;

    private function staffWithoutPermissions(): User
    {
        $staff = new User;
        $staff->forceFill([
            'name' => 'No permissions', 'email' => 'no-permissions@localhost.test',
            'password' => 'x', 'user_type' => 'staff', 'email_verified_at' => now(),
        ])->save();

        return $staff;
    }

    public function test_staff_cannot_take_over_the_owner_account_or_create_staff(): void
    {
        $owner = User::where('user_type', 'admin')->firstOrFail();
        $before = $owner->only('email', 'password');
        $role = DB::table('roles')->where('name', 'Super Admin')->value('id');

        $this->actingAs($this->staffWithoutPermissions())->patch(route('profile.update', $owner->id), [
            'name' => 'x', 'email' => 'attacker@localhost.test',
            'new_password' => 'secret12345', 'confirm_password' => 'secret12345',
        ])->assertForbidden();
        $this->post(route('staffs.store'), [
            'name' => 'x', 'email' => 'planted@localhost.test', 'password' => 'secret12345', 'role_id' => $role,
        ])->assertForbidden();

        $this->assertSame($before, $owner->fresh()->only('email', 'password'));
        $this->assertDatabaseMissing('users', ['email' => 'planted@localhost.test']);
    }

    public function test_admin_can_still_update_the_own_profile_and_mistyped_passwords_are_reported(): void
    {
        $owner = User::where('user_type', 'admin')->firstOrFail();

        $this->actingAs($owner)->patch(route('profile.update', $owner->id), [
            'name' => 'Renamed owner', 'email' => $owner->email,
        ])->assertRedirect();
        $this->assertSame('Renamed owner', $owner->fresh()->name);

        $this->patch(route('profile.update', $owner->id), [
            'name' => 'Renamed owner', 'email' => $owner->email,
            'new_password' => 'secret12345', 'confirm_password' => 'different1',
        ])->assertSessionHasErrors('confirm_password');
        $this->assertSame($owner->password, $owner->fresh()->password);
    }

    /** Actions every signed-in staff member may use: the dashboard, own profile and read-only form helpers. */
    private const OPEN_TO_ALL_STAFF = [
        'AdminController@', 'NotificationController@index', 'ProfileController@',
        'CouponController@get_coupon_form', 'ProductController@get_products_by_subcategory',
        'ProductController@sku_combination', 'ProductController@add_more_choice_option',
        'ProductController@product_search', 'ProductController@get_selected_products',
        'SizeChartController@get_combination',
    ];

    public function test_every_admin_action_is_protected_by_a_permission(): void
    {
        $unprotected = [];
        foreach (Route::getRoutes() as $route) {
            $action = str_replace('App\\Http\\Controllers\\', '', $route->getActionName());
            if (in_array('admin', $route->gatherMiddleware(), true)
                && !preg_grep('/^permission:/', array_filter($route->gatherMiddleware(), 'is_string'))
                && !IsAdmin::permissionFor($route)
                && !array_filter(self::OPEN_TO_ALL_STAFF, fn ($open) => str_starts_with($action, $open))) {
                $unprotected[] = $action . ' ' . $route->uri();
            }
        }
        sort($unprotected);

        $this->assertSame([], array_values(array_unique($unprotected)));
    }

    public function test_staff_with_the_permission_can_still_use_the_page(): void
    {
        $staff = $this->staffWithoutPermissions();
        $staff->givePermissionTo('add_brand');

        $this->actingAs($staff)->post(route('brands.store'), ['name' => 'Audit brand', 'logo' => null, 'meta_title' => null, 'meta_description' => null, 'slug' => null])
            ->assertRedirect(route('brands.index'));
        $this->assertDatabaseHas('brands', ['name' => 'Audit brand']);
    }

    public function test_staff_without_any_permission_and_guests_get_no_admin_page(): void
    {
        $this->standInForAddonLicenceCheck();
        $staff = $this->staffWithoutPermissions();
        $open = [];
        $guestOpen = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!in_array('GET', $route->methods(), true) || !in_array('admin', $route->gatherMiddleware(), true)
                || str_contains($uri, '{')
                || in_array($uri, ['admin', 'admin/profile', 'admin/profile/create', 'admin/all-notification'], true)
                || preg_match('#destroy|delete|ban|clear-cache|logout|convert|^demo/|insert_|migrate_|set-category|update#', $uri)) {
                continue;
            }
            $level = ob_get_level();
            auth()->logout();
            if ($this->get('/' . $uri)->getStatusCode() === 200) {
                $guestOpen[] = $uri;
            }
            if ($this->actingAs($staff)->get('/' . $uri)->getStatusCode() === 200) {
                $open[] = $uri;
            }
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }

        $this->assertSame([], $guestOpen, 'open to guests');
        $this->assertSame([], $open, "open to staff without permission:\n" . implode("\n", $open));
    }
}
