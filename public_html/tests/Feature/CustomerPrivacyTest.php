<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\MakesSellers;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\TestCase;

/** One shopper asks for another shopper's records, by id. */
class CustomerPrivacyTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;
    use StandsInForAddonLicenceCheck;

    public function test_a_shopper_cannot_read_or_change_another_shoppers_records(): void
    {
        $this->skipUnlessAddonsAreInstalled();
        $this->standInForAddonLicenceCheck();
        config(['app.system_key' => 'test-system-key', 'app.debug' => false]); // a debug page would echo the test's own queries
        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        $shopper = function (string $name) {
            $user = User::create(['name' => $name, 'email' => $name . '-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
            $user->forceFill(['user_type' => 'customer', 'email_verified_at' => now()])->save();

            return $user->fresh();
        };
        $owner = $shopper('owner');
        $other = $shopper('other');
        $secret = 'SECRET-' . uniqid();

        $order = DB::table('orders')->insertGetId(['user_id' => $owner->id, 'seller_id' => $seller->id, 'code' => $secret, 'date' => time(),
            'payment_status' => 'unpaid', 'delivery_status' => 'pending', 'shipping_address' => json_encode(['name' => $secret, 'phone' => $secret, 'email' => 'a@b.c', 'address' => $secret])]);
        $detail = DB::table('order_details')->insertGetId(['order_id' => $order, 'seller_id' => $seller->id, 'product_id' => $product,
            'variation' => '', 'quantity' => 1, 'price' => 100, 'delivery_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $address = DB::table('addresses')->insertGetId(['user_id' => $owner->id, 'address' => $secret, 'country_id' => 1, 'state_id' => 1,
            'phone' => $secret, 'created_at' => now(), 'updated_at' => now()]);
        $ticket = DB::table('tickets')->insertGetId(['user_id' => $owner->id, 'code' => random_int(100000, 999999), 'subject' => $secret, 'details' => $secret]);
        $chat = DB::table('conversations')->insertGetId(['sender_id' => $owner->id, 'receiver_id' => $seller->id, 'title' => $secret,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('messages')->insert(['conversation_id' => $chat, 'user_id' => $owner->id, 'message' => $secret, 'created_at' => now(), 'updated_at' => now()]);

        $web = [
            ['GET', "/invoice/$order"], ['GET', '/purchase_history/details/' . encrypt($order)], ['GET', '/re-order/' . encrypt($order)],
            ['POST', "/purchase_history/destroy/$order"], ['GET', "/refund-request/$detail"], ['POST', "/refund-request-send/$detail"],
            ['GET', "/addresses/$address/edit"], ['POST', "/addresses/update/$address"], ['GET', "/addresses/destroy/$address"],
            ['POST', "/addresses/destroy/$address"], ['GET', "/addresses/set-default/$address"], ['POST', "/addresses/set-default/$address"],
            ['GET', '/conversations/' . encrypt($chat)], ['GET', "/conversations/$chat"], ['GET', '/support_ticket/' . encrypt($ticket)],
            ['GET', "/support_ticket/$ticket"], ['POST', '/support_ticket/reply', ['ticket_id' => $ticket, 'reply' => 'mine now']],
            ['POST', '/messages', ['conversation_id' => $chat, 'message' => 'mine now']],
        ];
        $app = [
            ['GET', "/api/v2/invoice/download/$order"], ['GET', "/api/v2/purchase-history-details/$order"], ['GET', "/api/v2/purchase-history-items/$order"],
            ['GET', "/api/v2/re-order/$order"], ['GET', "/api/v2/order/cancel/$order"], ['GET', "/api/v2/user/shipping/delete/$address"],
            ['POST', '/api/v2/user/shipping/update', ['id' => $address, 'address' => 'mine now', 'country_id' => 1, 'state_id' => 1]],
            ['POST', '/api/v2/user/shipping/make_default', ['id' => $address]], ['GET', "/api/v2/chat/messages/$chat"],
            ['GET', "/api/v2/chat/get-new-messages/$chat/0"], ['POST', '/api/v2/chat/insert-message', ['conversation_id' => $chat, 'message' => 'mine now']],
            ['POST', '/api/v2/refund-request/send', ['id' => $detail, 'reason' => 'mine now']],
        ];
        foreach (['purchase-history-details', 'purchase-history-items', 'collection-summary', 'earning-summary', 'dashboard-summary', 'collection', 'earning',
            'deliveries/assigned', 'deliveries/completed', 'cancel-request'] as $call) {
            $app[] = ['GET', "/api/v2/delivery-boy/$call/" . (str_starts_with($call, 'purchase') || $call === 'cancel-request' ? $order : $owner->id)];
        }

        $leaks = [];
        foreach (array_merge($web, $app) as $call) {
            [$method, $url] = $call;
            $api = str_starts_with($url, '/api/');
            $this->app['session']->flush();
            $api ? Sanctum::actingAs($other->fresh(), ['*']) : $this->actingAs($other->fresh());
            $this->withHeaders(['System-Key' => 'test-system-key']);
            $level = ob_get_level();
            ob_start();
            $response = $api ? $this->json($method, $url, $call[2] ?? []) : $this->call($method, $url, $call[2] ?? []);
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            $body = (string) $response->baseResponse->getContent();
            if (str_contains($body, $secret) || str_starts_with($body, '%PDF')) {
                $leaks[] = "$method $url showed the owner's data";
            }
        }

        $this->assertSame([], $leaks, implode("\n", $leaks));
        $this->assertSame('pending', DB::table('orders')->where('id', $order)->value('delivery_status'), 'the order was cancelled');
        $this->assertSame($secret, DB::table('addresses')->where('id', $address)->value('address'), 'the address was changed or removed');
        $this->assertEquals(0, DB::table('addresses')->where('id', $address)->value('set_default'));
        $this->assertSame(0, DB::table('messages')->where('conversation_id', $chat)->where('user_id', $other->id)->count(), 'a message was added');
        $this->assertSame(0, DB::table('ticket_replies')->where('ticket_id', $ticket)->count(), 'a ticket reply was added');
        $this->assertSame(0, DB::table('refund_requests')->where('order_detail_id', $detail)->count(), 'a refund was requested');
    }
}
