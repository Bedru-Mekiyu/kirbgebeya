<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\MakesSellers;
use Tests\TestCase;

/** Deleting orders and categories, and a coupon whose minimum spend is no longer met. */
class CartCouponAndOrderDeleteTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;

    private function admin(): User
    {
        return User::where('user_type', 'admin')->firstOrFail();
    }

    private function order(User $seller, string $status): int
    {
        $order = DB::table('orders')->insertGetId(['seller_id' => $seller->id, 'code' => 'T-' . uniqid(), 'date' => time(),
            'payment_type' => 'cash_on_delivery', 'delivery_status' => $status, 'commission_calculated' => 1]);
        DB::table('commission_histories')->insert(['order_id' => $order, 'order_detail_id' => 0, 'seller_id' => $seller->id,
            'admin_commission' => 10, 'seller_earning' => 90, 'created_at' => now(), 'updated_at' => now()]);

        return $order;
    }

    public function test_deleting_a_cash_order_gives_back_only_the_commission_taken(): void
    {
        [$seller, $shop] = $this->seller();
        DB::table('business_settings')->where('type', 'product_manage_by_admin')->update(['value' => 0]);
        \Illuminate\Support\Facades\Cache::forget('business_settings');
        // the seller owed 30, 10 of it for this order
        DB::table('shops')->where('id', $shop)->update(['admin_to_pay' => -30]);

        $this->actingAs($this->admin())->post(route('orders.destroy', $this->order($seller, 'delivered')));
        $this->assertEquals(-20, DB::table('shops')->where('id', $shop)->value('admin_to_pay'));

        // cancelling had already given the commission back
        $this->actingAs($this->admin())->post(route('orders.destroy', $this->order($seller, 'cancelled')));
        $this->assertEquals(-20, DB::table('shops')->where('id', $shop)->value('admin_to_pay'));
    }

    public function test_an_admin_can_delete_a_category(): void
    {
        $category = \App\Models\Category::forceCreate(['name' => 'Gone soon', 'slug' => 'gone-' . uniqid(), 'parent_id' => 0]);

        $this->actingAs($this->admin())->post(route('categories.destroy', $category->id))->assertSessionHasNoErrors();
        $this->assertNull(\App\Models\Category::find($category->id));
    }

    public function test_a_coupon_is_dropped_when_the_cart_falls_below_its_minimum(): void
    {
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $buyer = User::create(['name' => 'Buyer', 'email' => 'buyer-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $buyer->forceFill(['user_type' => 'customer', 'email_verified_at' => now()])->save();
        $code = 'MIN' . random_int(1000, 9999);
        DB::table('coupons')->insert(['user_id' => $seller->id, 'type' => 'cart_base', 'code' => $code, 'discount' => 50,
            'discount_type' => 'amount', 'details' => json_encode(['min_buy' => 250, 'max_discount' => 50]),
            'start_date' => strtotime('-1 day'), 'end_date' => strtotime('+1 day')]);
        $line = fn (int $quantity) => DB::table('carts')->insertGetId(['user_id' => $buyer->id, 'owner_id' => $seller->id,
            'product_id' => $product, 'variation' => '', 'price' => 100, 'quantity' => $quantity, 'discount' => 25,
            'coupon_code' => $code, 'coupon_applied' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $kept = $line(1);
        $removed = $line(2);

        $this->actingAs($buyer)->post(route('cart.removeFromCart'), ['id' => $removed])->assertOk();

        $row = DB::table('carts')->where('id', $kept)->first();
        $this->assertSame(0, (int) $row->coupon_applied);
        $this->assertEquals(0, $row->discount);
    }
}
