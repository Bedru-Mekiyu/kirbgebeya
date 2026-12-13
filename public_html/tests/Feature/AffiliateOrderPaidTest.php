<?php

namespace Tests\Feature;

use App\Http\Controllers\AffiliateController;
use App\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AffiliateOrderPaidTest extends TestCase
{
    use DatabaseTransactions;

    public function test_affiliate_points_can_be_calculated_for_a_paid_order_with_products(): void
    {
        DB::table('addons')->updateOrInsert(['unique_identifier' => 'affiliate_system'], ['name' => 'affiliate', 'activated' => 1]);
        Cache::forget('addons');
        $order = Order::has('orderDetails.product')->first();
        if (!$order) {
            $this->markTestSkipped('No order with products in this database.');
        }

        (new AffiliateController)->processAffiliatePoints($order);

        $this->assertTrue($order->relationLoaded('orderDetails'));
    }
}
