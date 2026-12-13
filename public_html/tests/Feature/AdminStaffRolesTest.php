<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** The staff roles the live store uses must still be able to do their daily work. */
class AdminStaffRolesTest extends TestCase
{
    use DatabaseTransactions;

    private const INTERN = ['add_new_product', 'language_setup'];

    private const DELIVERY = ['delete_order', 'export_order', 'in_house_product_sale_report', 'update_order_delivery_status',
        'update_order_payment_status', 'view_all_orders', 'view_inhouse_orders', 'view_order_details',
        'view_pickup_point_orders', 'view_seller_orders'];

    private function staffWith(array $permissions): User
    {
        foreach ($permissions as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $role = Role::create(['name' => 'Audit ' . uniqid(), 'guard_name' => 'web']);
        $role->syncPermissions($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::create(['name' => 'Audit Staff', 'email' => 'audit-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill(['user_type' => 'staff', 'email_verified_at' => now()])->save();
        $user->assignRole($role);

        return $user;
    }

    public function test_intern_role_can_add_a_product_and_manage_languages(): void
    {
        $this->actingAs($this->staffWith(self::INTERN));
        $category = DB::table('categories')->where('digital', 0)->value('id');

        $this->get(route('products.create'))->assertOk();
        $this->post(route('products.sku_combination'), ['name' => 'x', 'unit_price' => 10])->assertOk();
        $this->post(route('products.add-more-choice-option'), ['attribute_id' => 0])->assertOk();
        $this->post(route('products.store'), [
            'name' => 'Audit Intern Product', 'unit' => 'pc', 'min_qty' => 1, 'unit_price' => 100,
            'category_ids' => [$category], 'category_id' => $category, 'tags' => [null], 'current_stock' => 3,
            'discount' => 0, 'discount_type' => 'amount', 'date_range' => null,
            'brand_id' => null, 'barcode' => null, 'description' => null, 'meta_title' => null, 'meta_description' => null,
            'meta_img' => null, 'thumbnail_img' => null, 'photos' => null, 'video_link' => null, 'pdf' => null,
            'sku' => null, 'external_link' => null, 'external_link_btn' => null, 'weight' => 0, 'low_stock_quantity' => 1,
            'shipping_type' => 'free', 'est_shipping_days' => null, 'colors_active' => null, 'flash_deal_id' => null, 'flash_discount' => null, 'flash_discount_type' => null,
            'tax_id' => [], 'tax' => [], 'tax_type' => [], 'lang' => 'en', 'digital' => 0, 'added_by' => 'admin', 'button' => 'publish',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['name' => 'Audit Intern Product']);
        $this->get(route('languages.index'))->assertOk();
    }

    public function test_delivery_role_can_work_through_orders(): void
    {
        Mail::fake();
        Notification::fake();
        $this->actingAs($this->staffWith(self::DELIVERY));
        $order = DB::table('orders')->where('delivery_status', 'pending')->first();
        if (!$order) {
            $this->markTestSkipped('No pending order in this database.');
        }

        $this->get(route('all_orders.index'))->assertOk();
        $this->get(route('all_orders.show', encrypt($order->id)))->assertOk();
        $this->post(route('orders.update_delivery_status'), ['order_id' => $order->id, 'status' => 'confirmed'])->assertOk();
        $this->post(route('orders.update_payment_status'), ['order_id' => $order->id, 'status' => 'paid'])->assertOk();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'delivery_status' => 'confirmed', 'payment_status' => 'paid']);
    }
}
