<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\TestCase;

/** Opens every read-only seller page, with the seller's own records, and fails on any server error. */
class SellerPagesSmokeTest extends TestCase
{
    use DatabaseTransactions;
    use StandsInForAddonLicenceCheck;

    public function test_seller_pages_open_without_a_server_error(): void
    {
        $this->skipUnlessAddonsAreInstalled();
        Mail::fake();
        Notification::fake();
        Http::fake();
        $this->standInForAddonLicenceCheck();

        $seller = User::where('user_type', 'seller')->whereHas('shop')
            ->withCount('products')->orderByDesc('products_count')->firstOrFail();
        $seller->forceFill(['email_verified_at' => now(), 'banned' => 0])->save();
        $product = DB::table('products')->where('user_id', $seller->id)->value('id') ?? 1;
        $order = DB::table('orders')->where('seller_id', $seller->id)->value('id') ?? 1;
        $failures = [];
        $opened = 0;

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if (!in_array('GET', $route->methods(), true) || !preg_match('#^seller[/_-]#', $uri)
                || in_array($route->getActionMethod(), ['logout', 'destroy'], true)) {
                continue;
            }
            $id = str_contains($uri, 'order') || str_contains($uri, 'invoice') ? $order : $product;
            // Detail links carry an encrypted id; a record that does not exist is a "not found".
            if (preg_match('#^seller/(orders|coupon|conversations/show|product-queries|support_ticket/show|digitalproducts/download)/\{#', $uri)) {
                $table = ['coupon' => 'coupons', 'conversations/show' => 'conversations', 'product-queries' => 'product_queries',
                    'support_ticket/show' => 'tickets'];
                foreach ($table as $part => $name) {
                    if (str_contains($uri, $part)) {
                        $column = $name === 'conversations' ? 'receiver_id' : ($name === 'product_queries' ? 'seller_id' : 'user_id');
                        $id = DB::table($name)->where($column, $seller->id)->value('id') ?? $id;
                    }
                }
                $id = encrypt($id);
            }
            // PDF downloads cannot be produced once the test runner has printed output.
            if (str_contains($uri, 'bulk-upload/download')) {
                continue;
            }
            $url = preg_replace('/\{[^}]+\}/', (string) $id, $uri);

            $level = ob_get_level();
            $response = $this->actingAs($seller)->get('/' . $url . '?lang=en');
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            $opened++;
            if ($response->getStatusCode() >= 500) {
                $error = $response->exception;
                $failures[] = $uri . ' -> ' . ($error ? substr($error->getMessage(), 0, 160) : $response->getStatusCode());
            }
        }

        $this->assertGreaterThan(30, $opened);
        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_a_tampered_link_is_not_found_rather_than_a_server_error(): void
    {
        $seller = User::where('user_type', 'seller')->whereHas('shop')->first();
        if (!$seller) {
            $this->markTestSkipped('This database has no seller.');
        }
        $seller->forceFill(['email_verified_at' => now(), 'banned' => 0])->save();

        $this->actingAs($seller)->get(route('seller.orders.show', 'not-a-real-id'))->assertNotFound();
    }
}
