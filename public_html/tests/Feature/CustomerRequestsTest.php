<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\MakesSellers;
use Tests\Feature\Concerns\StandsInForAddonLicenceCheck;
use Tests\TestCase;

/**
 * Sends every storefront page, form and app call an ordinary value, a missing one, an empty body and a
 * nonsense one. A shopper may be refused, but must never be shown a server error.
 */
class CustomerRequestsTest extends TestCase
{
    use DatabaseTransactions;
    use MakesSellers;
    use StandsInForAddonLicenceCheck;

    /** Admin, seller and maintenance routes, and ones that sign the visitor out or delete the account. */
    private const LEFT_OUT = '#^(admin|seller|api/v2/seller|_)|^shops/create|logout|account-deletion|^update(/|$)|purchase_code'
        . '|^convert_|^demo/|^migrate_|^insert_|^set-category|^update_seller|^translation-check|bulk-upload|invoice'
        // pages that belong to payment companies' own packages; none of them is switched on here
        . '|^payku/|^return/|^notify/|^myfatoorah/(checkout|process)#';

    public function test_no_guest_request_ends_in_a_server_error(): void
    {
        $this->sweep(false);
    }

    public function test_no_customer_request_ends_in_a_server_error(): void
    {
        $this->sweep(true);
    }

    public function test_bids_and_wallet_recharges_are_checked_on_the_server(): void
    {
        $this->skipUnlessAddonsAreInstalled();
        Mail::fake();
        $this->standInForAddonLicenceCheck();
        $this->withoutMiddleware(ThrottleRequests::class);
        [$seller] = $this->seller();
        $product = $this->product($seller);
        DB::table('products')->where('id', $product)->update(['published' => 1, 'auction_product' => 1, 'starting_bid' => 50,
            'auction_start_date' => time() - 60, 'auction_end_date' => time() + 3600]);
        $customer = User::create(['name' => 'Bidder', 'email' => 'bidder-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $customer->forceFill(['user_type' => 'customer', 'email_verified_at' => now()])->save();
        $this->actingAs($customer);
        $bid = fn ($amount) => $this->post(route('auction_product_bids.store'), ['product_id' => $product, 'amount' => $amount]);
        $highest = fn () => DB::table('auction_product_bids')->where('product_id', $product)->max('amount');

        $bid(10);
        $this->assertNull($highest(), 'a bid under the starting price was taken');
        $bid(60);
        $bid(55);
        $this->assertEquals(60, $highest());

        DB::table('products')->where('id', $product)->update(['auction_end_date' => time() - 1]);
        $bid(500);
        $this->assertEquals(60, $highest(), 'a bid after the auction closed was taken');

        $this->post(route('wallet_recharge.make_payment'), ['amount' => -500, 'payment_option' => 'Bank', 'trx_id' => 'x'])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, DB::table('wallets')->where('user_id', $customer->id)->count());

        // with no manual payment method set up, the recharge dialog sends no payment option
        $this->post(route('wallet_recharge.make_payment'), ['amount' => 150, 'trx_id' => 'x'])->assertSessionHasNoErrors();
        $this->assertEquals(150, DB::table('wallets')->where('user_id', $customer->id)->value('amount'));
    }

    private function sweep(bool $signedIn): void
    {
        $this->skipUnlessAddonsAreInstalled();
        Mail::fake();
        Notification::fake();
        Http::fake();
        $this->standInForAddonLicenceCheck();
        config(['app.system_key' => 'test-system-key']);
        $this->withoutMiddleware(ThrottleRequests::class);

        [$seller] = $this->seller();
        [$product] = $this->stocked($seller);
        DB::table('products')->where('id', $product)->update(['published' => 1, 'approved' => 1]);
        $customer = User::create(['name' => 'Shopper', 'email' => 'shopper-' . uniqid() . '@localhost.test', 'password' => bcrypt('Secret12345!')]);
        $customer->forceFill(['user_type' => 'customer', 'email_verified_at' => now()])->save();
        $order = DB::table('orders')->insertGetId(['user_id' => $customer->id, 'seller_id' => $seller->id, 'code' => 'T-' . uniqid(),
            'date' => time(), 'shipping_address' => json_encode(['name' => 'x'])]);
        $slugs = ['product' => DB::table('products')->where('id', $product)->value('slug'),
            'category' => DB::table('categories')->value('slug'), 'brand' => DB::table('brands')->value('slug'),
            'shop' => DB::table('shops')->where('user_id', $seller->id)->value('slug')];

        $junk = ['id' => 999999999, 'product_id' => 999999999, 'order_id' => 999999999, 'status' => 'x', 'code' => 'x',
            'name' => 'x', 'amount' => '-1', 'message' => 'x', 'quantity' => 'x', 'email' => 'x', 'phone' => 'x', 'type' => 'x'];
        $arrays = ['id' => ['x'], 'product_id' => ['x'], 'name' => ['x'], 'code' => ['x'], 'email' => ['x'], 'keyword' => ['x']];
        $failures = [];

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if (preg_match(self::LEFT_OUT, $uri)) {
                continue;
            }
            $api = str_starts_with($uri, 'api/');
            $method = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']))[0];
            $values = [null];
            if (str_contains($uri, '{')) {
                $real = str_contains($uri, 'slug') ? ($slugs[preg_match('#^(category|brand|shop)#', str_replace('api/v2/', '', $uri), $m) ? $m[1] : 'product'] ?? 'x')
                    : (preg_match('#order|purchase|invoice|refund|cancel#', $uri) ? $order : (str_contains($uri, 'shop') || str_contains($uri, 'seller') ? $seller->id : $product));
                $values = [$real, 999999999];
            }

            foreach ($values as $value) {
                $url = '/' . ($value === null ? $uri : preg_replace('/\{[^}]+\}/', (string) $value, $uri));
                foreach ($method === 'GET' ? [[], $arrays] : [[], $junk, $arrays] as $body) {
                    $level = ob_get_level();
                    ob_start();
                    if ($signedIn) {
                        $api ? Sanctum::actingAs($customer->fresh(), ['*']) : $this->actingAs($customer->fresh());
                    } else {
                        auth()->forgetGuards();
                    }
                    $this->app['session']->flush(); // rejected input must not be replayed into the next page
                    $this->withHeaders(['System-Key' => 'test-system-key']);
                    $response = $api ? $this->json($method, $url, $body) : $this->call($method, $url, $body);
                    while (ob_get_level() > $level) {
                        ob_end_clean();
                    }
                    if ($response->getStatusCode() >= 500) {
                        $error = $response->exception;
                        $where = $error ? str_replace(base_path() . '/', '', $error->getFile()) . ':' . $error->getLine() : '';
                        $failures["$method $uri"] ??= "$method $uri -> " . ($error ? substr($error->getMessage(), 0, 110) . " @ $where" : $response->getStatusCode())
                            . ($body === $arrays ? ' [arrays]' : ($body ? ' [junk]' : '')) . ($value === 999999999 ? ' [missing]' : '');
                    }
                }
            }
        }

        $this->assertSame([], array_values($failures), count($failures) . " failing\n" . implode("\n", $failures));
    }
}
