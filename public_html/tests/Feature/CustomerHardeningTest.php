<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** What a customer can reach and change on the website. */
class CustomerHardeningTest extends TestCase
{
    use DatabaseTransactions;

    private function customer(): User
    {
        $user = User::create(['name' => 'Audit customer', 'email' => 'audit-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $user->forceFill(['user_type' => 'customer', 'email_verified_at' => now()])->save();

        return $user;
    }

    private function conversation(User $from, User $to): int
    {
        return DB::table('conversations')->insertGetId(['sender_id' => $from->id, 'receiver_id' => $to->id, 'title' => 'Audit',
            'sender_viewed' => 1, 'receiver_viewed' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_opening_a_link_does_not_delete_the_account(): void
    {
        $me = $this->customer();

        $this->assertContains($this->actingAs($me)->get('/account-deletion')->getStatusCode(), [404, 405]);
        $this->assertDatabaseHas('users', ['id' => $me->id]);

        $this->post(route('account_delete'))->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $me->id]);
    }

    public function test_no_customer_link_changes_data(): void
    {
        foreach (['account_delete', 'purchase_history.destroy', 'conversations.destroy', 'customer_products.destroy',
            'addresses.destroy', 'addresses.set_default', 'followed_seller.store', 'followed_seller.remove'] as $name) {
            $this->assertSame(['POST'], app('router')->getRoutes()->getByName($name)->methods(), $name);
        }
    }

    public function test_the_storefront_posts_every_changing_link(): void
    {
        $html = $this->actingAs($this->customer())->get(route('wallet.index'))->assertOk()->getContent();
        preg_match('/data-post-links="([^"]*)"/', $html, $found);
        $patterns = json_decode(html_entity_decode($found[1] ?? '[]'), true);

        foreach (['/account-deletion', '/addresses/destroy/1', '/addresses/set-default/1', '/purchase_history/destroy/1',
            '/conversations/destroy/abc', '/customer_products/destroy/1', '/followed-seller/remove', '/followed-seller/store'] as $path) {
            $this->assertNotEmpty(array_filter($patterns, fn ($p) => preg_match('#' . $p . '#', $path)), $path);
        }
    }

    public function test_only_staff_can_read_the_shops_product_questions(): void
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $asker = $this->customer();
        $id = DB::table('product_queries')->insertGetId(['customer_id' => $asker->id, 'seller_id' => $admin->id,
            'product_id' => DB::table('products')->value('id'), 'question' => 'Audit question', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->customer());

        $this->get(route('product-queries.index'))->assertForbidden();
        $this->get(route('product-queries.show', encrypt($id)))->assertForbidden();
    }

    public function test_only_permitted_people_can_delete_or_read_a_conversation(): void
    {
        $from = $this->customer();
        $id = $this->conversation($from, $this->customer());
        $this->actingAs($this->customer());

        $this->post(route('conversations.destroy', encrypt($id)))->assertForbidden();
        $this->post(route('conversations.refresh'), ['id' => encrypt($id)])->assertForbidden();
        $this->assertDatabaseHas('conversations', ['id' => $id, 'receiver_viewed' => 0]);

        $this->actingAs(User::where('user_type', 'admin')->firstOrFail())->post(route('conversations.destroy', encrypt($id)));
        $this->assertDatabaseMissing('conversations', ['id' => $id]);
    }

    public function test_the_app_cannot_reorder_another_persons_order(): void
    {
        config(['app.system_key' => 'audit-system-key']);
        $owner = $this->customer();
        $order = new \App\Models\Order();
        $order->forceFill(['user_id' => $owner->id, 'code' => 'AUDIT-' . uniqid(), 'grand_total' => 10, 'date' => time()])->save();
        $stranger = $this->customer();
        \Laravel\Sanctum\Sanctum::actingAs($stranger);
        DB::table('order_details')->insert(['order_id' => $order->id, 'product_id' => DB::table('products')->where('published', 1)->where('approved', 1)->where('digital', 0)->value('id'),
            'quantity' => 1, 'price' => 10, 'created_at' => now(), 'updated_at' => now()]);

        $this->getJson('/api/v2/re-order/' . $order->id, ['System-Key' => 'audit-system-key'])->assertNotFound();
        $this->assertDatabaseMissing('carts', ['user_id' => $stranger->id]);

        \Laravel\Sanctum\Sanctum::actingAs($owner);
        $this->getJson('/api/v2/re-order/' . $order->id, ['System-Key' => 'audit-system-key'])->assertOk()->assertJsonStructure(['success_msgs', 'failed_msgs']);
    }
}
