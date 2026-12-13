<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A link on another site, or inside a customer's message, must not be able to change anything
 * when a signed in admin opens it.
 */
class AdminNoChangesByLinkTest extends TestCase
{
    use DatabaseTransactions;

    /** Controller methods that change data or switch the signed in user. */
    private const CHANGES = '#(^DemoController@)|@(destroy\w*|\w+_destroy\w*|bid_destroy\w*|ban|login|duplicate|clearCache|'
        . 'approve_(seller|user)|reject_(seller|user|withdraw_request)|create_admin_permissions)$#';

    private function adminRoutes(): iterable
    {
        foreach (Route::getRoutes() as $route) {
            if (in_array('admin', $route->gatherMiddleware(), true)) {
                yield class_basename($route->getActionName()) => $route;
            }
        }
    }

    public function test_no_admin_link_changes_anything(): void
    {
        $open = [];
        foreach ($this->adminRoutes() as $action => $route) {
            if (in_array('GET', $route->methods(), true) && preg_match(self::CHANGES, $action)) {
                $open[] = $route->uri();
            }
        }

        $this->assertSame([], $open);
    }

    public function test_updater_steps_that_change_data_need_a_signed_link(): void
    {
        // Read from the router: calling these unguarded would run the upgrade.
        foreach (['update.step2', 'update.step3'] as $name) {
            $this->assertContains('signed:relative', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
    }

    public function test_opening_a_delete_link_keeps_the_record_and_submitting_it_deletes(): void
    {
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
        $id = DB::table('brands')->insertGetId(['name' => 'Audit link brand', 'slug' => 'audit-link-brand', 'top' => 0]);

        $this->get("/admin/brands/destroy/$id")->assertStatus(405);
        $this->assertDatabaseHas('brands', ['id' => $id]);

        $this->post(route('brands.destroy', $id))->assertRedirect();
        $this->assertDatabaseMissing('brands', ['id' => $id]);
    }

    public function test_admin_layout_submits_every_such_link_as_a_form(): void
    {
        $html = $this->actingAs(User::where('user_type', 'admin')->firstOrFail())->get(route('brands.index'))->assertOk()->getContent();
        preg_match('#data-post-links="([^"]*)"#', $html, $m);
        $patterns = json_decode(html_entity_decode($m[1] ?? '[]', ENT_QUOTES), true);
        $missing = [];

        foreach ($this->adminRoutes() as $action => $route) {
            // A link can only ever become a POST, and maintenance routes have no button anywhere.
            if (!preg_match(self::CHANGES, $action) || !in_array('POST', $route->methods(), true)
                || preg_match('#^DemoController@|@create_admin_permissions$#', $action)) {
                continue;
            }
            $path = '/' . preg_replace('#\{[^}]+\}#', '7', $route->uri());
            if (!collect($patterns)->contains(fn ($pattern) => preg_match('#' . $pattern . '#', $path))) {
                $missing[] = $path;
            }
        }

        $this->assertSame([], $missing);
    }
}
