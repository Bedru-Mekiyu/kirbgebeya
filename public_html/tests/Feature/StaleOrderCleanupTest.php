<?php

namespace Tests\Feature;

use App\Models\CombinedOrder;
use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\MakesSellers;
use Tests\TestCase;

/** An online payment nobody finished must give its stock back, and nothing else may be cancelled. */
class StaleOrderCleanupTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;

    private int $stock;
    private int $product;
    private int $owner;

    protected function setUp(): void
    {
        parent::setUp();
        [$seller] = $this->seller();
        $this->owner = $seller->id;
        [$this->product, $this->stock] = $this->stocked($seller);
        DB::table('product_stocks')->where('id', $this->stock)->update(['qty' => 3]);
    }

    private function order(array $order = [], int $hoursOld = 72): int
    {
        $id = DB::table('orders')->insertGetId($order + ['user_id' => null, 'guest_id' => null, 'code' => 'ST-' . uniqid(), 'grand_total' => 100, 'date' => time(),
            'payment_type' => 'chapa', 'payment_status' => 'unpaid', 'delivery_status' => 'pending', 'shipping_address' => '{}',
            'created_at' => now()->subHours($hoursOld), 'updated_at' => now()->subHours($hoursOld)]);
        DB::table('order_details')->insert(['order_id' => $id, 'product_id' => $this->product, 'seller_id' => $this->owner, 'price' => 100, 'quantity' => 2,
            'payment_status' => 'unpaid', 'delivery_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function status(int $id): string
    {
        return Order::findOrFail($id)->delivery_status . '/' . DB::table('order_details')->where('order_id', $id)->value('delivery_status');
    }

    public function test_an_unpaid_online_order_is_cancelled_and_its_stock_returned(): void
    {
        $id = $this->order();

        $this->artisan('kirb:cancel-stale-orders')->assertExitCode(0);

        $this->assertSame('cancelled/cancelled', $this->status($id));
        $this->assertEquals(5, DB::table('product_stocks')->where('id', $this->stock)->value('qty'));
        $this->artisan('kirb:cancel-stale-orders')->assertExitCode(0);
        $this->assertEquals(5, DB::table('product_stocks')->where('id', $this->stock)->value('qty'), 'stock was returned twice');
    }

    public function test_orders_that_are_not_abandoned_online_payments_are_left_alone(): void
    {
        $cases = [
            'recent' => $this->order([], 5),
            'paid' => $this->order(['payment_status' => 'paid']),
            'cash on delivery' => $this->order(['payment_type' => 'cash_on_delivery']),
            'bank transfer awaiting proof' => $this->order(['payment_type' => 'offline_payment']),
            'already on its way' => $this->order(['delivery_status' => 'on_the_way']),
        ];
        if (Schema::hasColumn('orders', 'manual_payment')) {
            $cases['bank transfer flagged manual'] = $this->order(['manual_payment' => 1]);
        }
        if (Schema::hasColumn('orders', 'order_from')) {
            $cases['counter sale'] = $this->order(['order_from' => 'pos']);
        }

        $this->artisan('kirb:cancel-stale-orders')->assertExitCode(0);

        foreach ($cases as $name => $id) {
            $this->assertStringNotContainsString('cancelled', $this->status($id), $name . ' was cancelled');
        }
        $this->assertEquals(3, DB::table('product_stocks')->where('id', $this->stock)->value('qty'));
    }

    /** A Chapa order that has a payment reference, as the checkout stores it. */
    private function chapaOrderWithReference(): array
    {
        $combined = new CombinedOrder();
        $combined->user_id = $this->owner;
        $combined->grand_total = 100;
        $combined->save();
        $ref = 'kirbgebeya-' . $combined->id . '-' . \Illuminate\Support\Str::uuid();
        $id = $this->order(['combined_order_id' => $combined->id, 'tx_ref' => $ref, 'payment_details' => json_encode(['tx_ref' => $ref, 'tx_refs' => [$ref]])]);

        return [$id, $ref];
    }

    private function chapaSays(string $ref, string $status)
    {
        return Http::response(['status' => 'success', 'message' => 'ok', 'data' => ['status' => $status, 'currency' => 'ETB', 'amount' => 100, 'tx_ref' => $ref]]);
    }

    public function test_a_chapa_order_that_was_paid_but_never_confirmed_is_confirmed_not_cancelled(): void
    {
        config(['services.chapa.secret' => 'test-key']);
        [$id, $ref] = $this->chapaOrderWithReference();
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->chapaSays($ref, 'success')]);

        $this->artisan('kirb:cancel-stale-orders')->assertExitCode(0);

        $this->assertSame('paid', Order::findOrFail($id)->payment_status);
        $this->assertStringNotContainsString('cancelled', $this->status($id));
        $this->assertEquals(3, DB::table('product_stocks')->where('id', $this->stock)->value('qty'));
    }

    public function test_a_chapa_order_is_kept_when_chapa_cannot_be_asked(): void
    {
        config(['services.chapa.secret' => 'test-key']);
        [$id] = $this->chapaOrderWithReference();
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => Http::response('down', 503)]);

        $this->artisan('kirb:cancel-stale-orders')->assertExitCode(0);

        $this->assertStringNotContainsString('cancelled', $this->status($id));
        $this->assertEquals(3, DB::table('product_stocks')->where('id', $this->stock)->value('qty'));
    }

    public function test_a_chapa_order_chapa_says_was_not_paid_is_cancelled(): void
    {
        config(['services.chapa.secret' => 'test-key']);
        [$id, $ref] = $this->chapaOrderWithReference();
        Http::fake(['api.chapa.co/v1/transaction/verify/*' => $this->chapaSays($ref, 'failed')]);

        $this->artisan('kirb:cancel-stale-orders')->assertExitCode(0);

        $this->assertSame('cancelled/cancelled', $this->status($id));
        $this->assertEquals(5, DB::table('product_stocks')->where('id', $this->stock)->value('qty'));
    }
}
