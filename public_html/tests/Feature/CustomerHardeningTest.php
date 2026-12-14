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
    use \Tests\Feature\Concerns\MakesSellers;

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

    /** @return array{0: User, 1: int} a customer and one bought item of theirs */
    private function boughtItem(string $payment = 'paid', string $delivery = 'delivered', int $daysAgo = 0): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('refund_requests') || !addon_is_activated('refund_request')) {
            $this->markTestSkipped('Needs the refund add-on tables.');
        }
        DB::table('business_settings')->updateOrInsert(['type' => 'refund_request_time'], ['value' => '7']);
        \Illuminate\Support\Facades\Cache::forget('business_settings');
        $buyer = $this->customer();
        $product = DB::table('products')->value('id');
        DB::table('products')->where('id', $product)->update(['refundable' => 1]);
        $order = new \App\Models\Order();
        $order->forceFill(['user_id' => $buyer->id, 'code' => 'AUDIT-' . uniqid(), 'grand_total' => 10, 'date' => time(),
            'payment_status' => $payment, 'delivery_status' => $delivery])->save();
        $item = DB::table('order_details')->insertGetId(['order_id' => $order->id, 'product_id' => $product, 'seller_id' => User::where('user_type', 'admin')->value('id'),
            'quantity' => 1, 'price' => 10, 'tax' => 0, 'payment_status' => $payment, 'delivery_status' => $delivery,
            'created_at' => now()->subDays($daysAgo), 'updated_at' => now()]);

        return [$buyer, $item];
    }

    private function askForRefund(User $buyer, int $item): void
    {
        $this->actingAs($buyer)->post(route('refund_request_send', $item), ['reason' => 'Audit']);
    }

    private function requests(int $item): int
    {
        return DB::table('refund_requests')->where('order_detail_id', $item)->count();
    }

    public function test_admin_is_warned_before_refunding_without_the_sellers_approval(): void
    {
        [$buyer, $item] = $this->boughtItem();
        [$seller] = $this->seller();
        DB::table('order_details')->where('id', $item)->update(['seller_id' => $seller->id]);
        DB::table('products')->where('id', DB::table('order_details')->where('id', $item)->value('product_id'))->update(['added_by' => 'seller']);
        $this->askForRefund($buyer, $item);
        $refund = DB::table('refund_requests')->where('order_detail_id', $item)->value('id');
        $list = fn () => $this->actingAs(User::where('user_type', 'admin')->firstOrFail())->get(route('refund_requests_all'))->assertOk();

        $list()->assertSee("refund_request_money('{$refund}', true)", false);
        DB::table('refund_requests')->where('id', $refund)->update(['seller_approval' => 1]);
        $list()->assertSee("refund_request_money('{$refund}', false)", false);
    }

    public function test_offline_payment_details_cannot_reopen_a_paid_or_cancelled_order(): void
    {
        $this->skipUnlessOfflinePaymentIsInstalled();
        $buyer = $this->customer();
        $order = function (string $payment, string $delivery) use ($buyer) {
            $order = new \App\Models\Order();
            $order->forceFill(['user_id' => $buyer->id, 'code' => 'AUDIT-' . uniqid(), 'grand_total' => 10, 'date' => time(),
                'payment_type' => 'chapa', 'payment_status' => $payment, 'delivery_status' => $delivery])->save();

            return $order;
        };
        $send = fn ($o) => $this->actingAs($buyer)->post(route('purchase_history.make_payment'),
            ['order_id' => $o->id, 'name' => 'A', 'amount' => 10, 'trx_id' => 'T1', 'payment_option' => 'Bank']);

        foreach ([$order('paid', 'delivered'), $order('unpaid', 'cancelled')] as $closed) {
            $send($closed)->assertForbidden();
            $this->assertSame([$closed->payment_status, 'chapa'], [$closed->fresh()->payment_status, $closed->fresh()->payment_type]);
        }

        $open = $order('unpaid', 'pending');
        $send($open);
        $this->assertSame('Submitted', $open->fresh()->payment_status);
    }

    private function skipUnlessOfflinePaymentIsInstalled(): void
    {
        if (!\Illuminate\Support\Facades\Route::has('purchase_history.make_payment')
            || !\Illuminate\Support\Facades\Schema::hasColumn('orders', 'manual_payment')) {
            $this->markTestSkipped('The offline payment add-on is not installed in this database.');
        }
    }

    public function test_a_refund_can_be_asked_for_once_on_a_paid_delivered_item(): void
    {
        [$buyer, $item] = $this->boughtItem();

        $this->askForRefund($buyer, $item);
        $this->askForRefund($buyer, $item);

        $this->assertSame(1, $this->requests($item));
    }

    public function test_no_refund_without_payment_delivery_or_after_the_time_limit(): void
    {
        foreach ([['unpaid', 'delivered', 0], ['paid', 'pending', 0], ['paid', 'delivered', 30]] as [$payment, $delivery, $days]) {
            [$buyer, $item] = $this->boughtItem($payment, $delivery, $days);
            $this->askForRefund($buyer, $item);

            $this->assertSame(0, $this->requests($item), "$payment $delivery $days");
        }
    }

    public function test_the_app_applies_the_same_refund_rules(): void
    {
        config(['app.system_key' => 'audit-system-key']);
        [$buyer, $item] = $this->boughtItem('unpaid');
        \Laravel\Sanctum\Sanctum::actingAs($buyer);
        $send = fn () => $this->postJson('/api/v2/refund-request/send', ['id' => $item, 'reason' => 'Audit'], ['System-Key' => 'audit-system-key']);

        $send()->assertStatus(422)->assertJson(['success' => false]);
        $this->assertSame(0, $this->requests($item));

        DB::table('order_details')->where('id', $item)->update(['payment_status' => 'paid']);
        $send()->assertOk()->assertJson(['success' => true]);
        $send()->assertStatus(422);
        $this->assertSame(1, $this->requests($item));
    }
}
