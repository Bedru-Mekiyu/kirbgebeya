<?php

namespace Tests\Feature;

use App\Http\Controllers\SearchController;
use App\Jobs\SendFirebaseNotificationJob;
use App\Jobs\SendOrderSmsJob;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Search;
use App\Models\User;
use App\Notifications\OrderNotification;
use App\Utility\CategoryUtility;
use App\Utility\NotificationUtility;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

class HighConcurrencyOptimizationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_homepage_renders_sections_server_side_without_post_ajax_amplification()
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        $html = $response->getContent();
        $this->assertStringContainsString('id="section_featured"', $html);
        $this->assertStringContainsString('id="section_best_selling"', $html);
        $this->assertStringContainsString('id="section_newest"', $html);
        $this->assertStringContainsString('id="section_home_categories"', $html);

        $this->assertStringNotContainsString('/home/section/featured', $html);
        $this->assertStringNotContainsString('/home/section/best-selling', $html);
        $this->assertStringNotContainsString('/home/section/newest-products', $html);
        $this->assertStringNotContainsString('/home/section/auction_products', $html);
        $this->assertStringNotContainsString('/home/section/home-categories', $html);

        $this->assertMatchesRegularExpression('/assets\/js\/aiz-core\.js\?v=\d+/', $html);
    }

    public function test_translate_updates_shared_cache_so_missing_key_does_not_repeat_db_writes()
    {
        Cache::forget('translations-en');
        app()->forgetScopedInstances();

        $key = '__concurrency_test_key_' . uniqid() . '__';
        $first = translate($key);
        $this->assertSame($key, $first);

        $cachedMap = Cache::get('translations-en');
        $langKey = preg_replace('/[^A-Za-z0-9\_]/', '', str_replace(' ', '_', strtolower($key)));
        $this->assertIsArray($cachedMap);
        $this->assertArrayHasKey($langKey, $cachedMap);

        app()->forgetScopedInstances();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $second = translate($key);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame($key, $second);
        $this->assertCount(0, $queries);
    }

    public function test_catalog_and_locale_helpers_use_cache_with_zero_queries_when_warm()
    {
        Session::put('currency_code', 'ETB');

        // Warm caches
        get_active_countries();
        get_active_taxes();
        get_all_active_currency();
        get_system_currency();
        get_best_sellers(10);

        $brandIds = Brand::limit(3)->pluck('id')->toArray();
        if (!empty($brandIds)) {
            get_brands($brandIds);
        }
        $catIds = Category::limit(3)->pluck('id')->toArray();
        if (!empty($catIds)) {
            get_category($catIds);
            CategoryUtility::children_ids($catIds[0]);
        }

        app()->forgetScopedInstances();
        DB::enableQueryLog();
        DB::flushQueryLog();

        get_active_countries();
        get_active_taxes();
        get_all_active_currency();
        get_system_currency();
        get_best_sellers(10);
        if (!empty($brandIds)) {
            get_brands($brandIds);
        }
        if (!empty($catIds)) {
            get_category($catIds);
            CategoryUtility::children_ids($catIds[0]);
        }

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries);
    }

    public function test_checkout_notifications_sms_and_fcm_are_queued()
    {
        $this->assertTrue(is_subclass_of(OrderNotification::class, ShouldQueue::class));

        Queue::fake();
        Notification::fake();

        $customer = User::where('user_type', 'customer')->firstOrFail();
        $customer->device_token = 'test-fcm-device-token';

        $order = new Order();
        $order->id = 999999;
        $order->user_id = $customer->id;
        $order->seller_id = $customer->id;
        $order->code = 'TEST-Q-' . uniqid();
        $order->setRelation('user', $customer);
        $order->setRelation('orderDetails', collect());

        $firebaseSetting = \App\Models\BusinessSetting::where('type', 'google_firebase')->first() ?? new \App\Models\BusinessSetting();
        $firebaseSetting->type = 'google_firebase';
        $firebaseSetting->value = '1';
        $firebaseSetting->save();

        Cache::put('addons_map_v1', ['otp_system' => true], 60);
        Cache::put('sms_template_order_placement_active', true, 60);
        app()->forgetScopedInstances();

        $req = Request::create('/checkout', 'POST');
        NotificationUtility::sendOrderPlacedNotification($order, $req);

        Notification::assertSentTo($customer, OrderNotification::class);
        Queue::assertPushed(SendFirebaseNotificationJob::class, function ($job) use ($order) {
            return $job->payload['device_token'] === 'test-fcm-device-token'
                && $job->payload['id'] === $order->id;
        });
        Queue::assertPushed(SendOrderSmsJob::class, function ($job) use ($order) {
            return $job->orderId === $order->id;
        });
    }

    public function test_ajax_search_caches_results_and_search_store_is_atomic()
    {
        $product = Product::where('published', 1)->where('approved', 1)->firstOrFail();
        $keyword = mb_substr(trim((string) $product->name), 0, 12);

        $first = $this->post('/ajax-search', ['search' => $keyword]);
        $first->assertStatus(200);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $second = $this->post('/ajax-search', ['search' => $keyword]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $second->assertStatus(200);
        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertCount(0, $queries);

        $ctrl = new SearchController();
        $term = 'uniq_search_' . uniqid();
        $ctrl->store(Request::create('/search', 'POST', ['keyword' => $term]));
        $ctrl->store(Request::create('/search', 'POST', ['keyword' => $term]));
        $ctrl->store(Request::create('/search', 'POST', ['keyword' => '   ']));

        $row = Search::where('query', $term)->first();
        $this->assertNotNull($row);
        $this->assertSame(2, (int) $row->count);
    }

    public function test_best_selling_related_and_price_stats_helpers_cache_and_invalidate()
    {
        $product = Product::where('published', 1)->where('approved', 1)->firstOrFail();

        // Warm seller-scoped best selling and price stats caches
        get_best_selling_products(6, $product->user_id);
        $count = get_products_count();
        $minPrice = get_product_min_unit_price();
        $maxPrice = get_product_max_unit_price();

        $this->assertGreaterThan(0, $count);
        $this->assertNotNull($minPrice);
        $this->assertNotNull($maxPrice);

        // Warm related products cache (empty FQB list should still cache empty collection cleanly)
        $product->frequently_bought_selection_type = 'product';
        get_related_products($product);

        DB::enableQueryLog();
        DB::flushQueryLog();

        get_best_selling_products(6, $product->user_id);
        $this->assertSame($count, get_products_count());
        $this->assertSame($minPrice, get_product_min_unit_price());
        $this->assertSame($maxPrice, get_product_max_unit_price());
        $related = get_related_products($product);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries);
        $this->assertCount(0, $related);

        // Saving a product must bump products_cache_ver
        $verBefore = (int) Cache::get('products_cache_ver', 1);
        $product->touch();
        $verAfter = (int) Cache::get('products_cache_ver', 1);
        $this->assertGreaterThan($verBefore, $verAfter);
    }

    public function test_warm_product_category_and_search_routes_avoid_redundant_queries()
    {
        $product = Product::where('published', 1)->where('approved', 1)->where('auction_product', 0)->firstOrFail();
        $category = Category::firstOrFail();

        $productPath = '/product/' . $product->slug;
        $categoryPath = '/category/' . $category->slug;
        $searchPath = '/search?keyword=' . urlencode(mb_substr((string) $product->name, 0, 8));

        // Warm caches
        $this->get($productPath)->assertStatus(200);
        $this->get($categoryPath)->assertStatus(200);
        $this->get($searchPath)->assertStatus(200);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->get($productPath)->assertStatus(200);
        $this->get($categoryPath)->assertStatus(200);
        $this->get($searchPath)->assertStatus(200);

        $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();

        $this->assertStringNotContainsString('from `attribute_values`', $queries);
        $this->assertStringNotContainsString('min(`unit_price`)', $queries);
        $this->assertStringNotContainsString('max(`unit_price`)', $queries);
        $this->assertStringNotContainsString('from `frequently_bought_products`', $queries);
        $this->assertStringNotContainsString('from `products`', $queries);
        $this->assertStringNotContainsString('from `product_queries`', $queries);
        $this->assertStringNotContainsString('from `reviews`', $queries);
    }

    public function test_public_catalog_guest_requests_are_stateless_and_emit_lscache_headers()
    {
        $product = Product::where('published', 1)->where('approved', 1)->where('auction_product', 0)->firstOrFail();

        foreach (['/', '/product/' . $product->slug, '/search'] as $path) {
            $res = $this->get($path);
            $res->assertStatus(200);
            $this->assertSame('public,max-age=120', $res->headers->get('X-LiteSpeed-Cache-Control'), "Missing LSCache header on {$path}");
            $this->assertEmpty($res->headers->getCookies(), "Expected zero Set-Cookie headers on stateless {$path}");
        }

        $csrfRes = $this->get('/refresh-csrf');
        $csrfRes->assertStatus(200);
        $this->assertNotEmpty(trim($csrfRes->getContent()));
        $this->assertSame('no-cache', $csrfRes->headers->get('X-LiteSpeed-Cache-Control'));

        $customer = User::where('user_type', 'customer')->firstOrFail();
        $authRes = $this->actingAs($customer)->get('/');
        $authRes->assertStatus(200);
        $this->assertNull($authRes->headers->get('X-LiteSpeed-Cache-Control'));
    }

    public function test_category_nav_element_list_is_cached()
    {
        $category = Category::where('level', 0)->firstOrFail();

        $first = $this->post('/category/nav-element-list', ['id' => $category->id]);
        $first->assertStatus(200);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $second = $this->post('/category/nav-element-list', ['id' => $category->id]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $second->assertStatus(200);
        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertCount(0, $queries);
    }

    public function test_resilient_mysql_connector_retries_transient_connection_limit_errors()
    {
        $connector = app('db.connector.mysql');
        $this->assertInstanceOf(\App\Database\Connectors\ResilientMySqlConnector::class, $connector);

        $sleeps = [];
        $testConnector = new \App\Database\Connectors\ResilientMySqlConnector(4, 10, function (int $ms) use (&$sleeps) {
            $sleeps[] = $ms;
        });

        $attempts = 0;
        $result = $testConnector->connectWithRetry(function () use (&$attempts) {
            $attempts++;
            if ($attempts < 3) {
                $e = new \PDOException("SQLSTATE[HY000] [1203] User kirbgebeyacom already has more than 'max_user_connections' active connections");
                $e->errorInfo = ['HY000', 1203, 'max_user_connections'];
                throw $e;
            }
            return 'connected';
        });

        $this->assertSame('connected', $result);
        $this->assertSame(3, $attempts);
        $this->assertCount(2, $sleeps);

        $nonTransientAttempts = 0;
        $nonTransientSleeps = [];
        $nonTransientConnector = new \App\Database\Connectors\ResilientMySqlConnector(4, 10, function (int $ms) use (&$nonTransientSleeps) {
            $nonTransientSleeps[] = $ms;
        });

        try {
            $nonTransientConnector->connectWithRetry(function () use (&$nonTransientAttempts) {
                $nonTransientAttempts++;
                $e = new \PDOException('SQLSTATE[HY000] [1045] Access denied for user');
                $e->errorInfo = ['HY000', 1045, 'Access denied'];
                throw $e;
            });
            $this->fail('Expected PDOException to be thrown immediately');
        } catch (\PDOException $e) {
            $this->assertSame(1, $nonTransientAttempts);
            $this->assertCount(0, $nonTransientSleeps);
        }
    }

    public function test_layout_avoids_eager_csrf_minting_and_uses_stateless_get_endpoints()
    {
        $response = $this->get('/');
        $response->assertStatus(200);
        $html = $response->getContent();

        $this->assertStringNotContainsString("['pointerdown', 'keydown', 'focusin']", $html);
        $this->assertStringContainsString("type:\"GET\"", $html);
        $this->assertStringContainsString("item.name !== '_token'", $html);
        $this->assertStringContainsString("searchResultCache", $html);
        $this->assertStringContainsString("categoryMenuCache", $html);
    }

    public function test_stateless_get_ajax_endpoints_emit_lscache_headers_and_use_zero_queries_when_warm()
    {
        $product = Product::where('published', 1)->where('approved', 1)->where('auction_product', 0)->firstOrFail();
        $category = Category::where('level', 0)->firstOrFail();
        $keyword = mb_substr(trim((string) $product->name), 0, 8);

        $ajaxHeaders = ['X-Requested-With' => 'XMLHttpRequest'];
        $endpoints = [
            '/ajax-search?search=' . urlencode($keyword) => 120,
            '/category/nav-element-list?id=' . $category->id => 300,
            '/product/variant-price?id=' . $product->id . '&quantity=1' => 120,
        ];

        // Warm caches via stateless GET AJAX requests
        foreach ($endpoints as $url => $ttl) {
            $res = $this->withHeaders($ajaxHeaders)->get($url);
            $res->assertStatus(200);
            $this->assertSame("public,max-age={$ttl}", $res->headers->get('X-LiteSpeed-Cache-Control'), "Missing LSCache header on {$url}");
            $this->assertEmpty($res->headers->getCookies(), "Expected zero Set-Cookie headers on {$url}");
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        foreach ($endpoints as $url => $ttl) {
            $res = $this->withHeaders($ajaxHeaders)->get($url);
            $res->assertStatus(200);
            $this->assertSame("public,max-age={$ttl}", $res->headers->get('X-LiteSpeed-Cache-Control'));
            $this->assertEmpty($res->headers->getCookies());
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'Expected 0 SQL queries on warm GET ajax-search, category nav, and variant-price');
    }

    public function test_additional_public_catalog_routes_emit_lscache_headers_without_cookies()
    {
        $expectedTtls = [
            '/blog' => 900,
            '/categories' => 900,
            '/flash-deals' => 120,
            '/todays-deal' => 120,
            '/terms' => 3600,
            '/sitemap.xml' => 3600,
        ];

        foreach ($expectedTtls as $path => $ttl) {
            $res = $this->get($path);
            $res->assertStatus(200);
            $this->assertSame("public,max-age={$ttl}", $res->headers->get('X-LiteSpeed-Cache-Control'), "Unexpected LSCache TTL on {$path}");
            $cacheControl = (string) $res->headers->get('Cache-Control');
            $this->assertStringContainsString('public', $cacheControl, "Expected public Cache-Control on {$path}");
            $this->assertStringNotContainsString('private', $cacheControl, "Unexpected private Cache-Control on {$path}");
            $this->assertEmpty($res->headers->getCookies(), "Expected zero Set-Cookie headers on {$path}");
        }
    }

    public function test_stateless_api_cache_middleware_caches_only_safe_public_catalog_gets()
    {
        $middleware = new \App\Http\Middleware\StatelessApiCache();

        $okJson = fn () => response()->json(['data' => ['ok' => true]], 200);

        $publicReq = Request::create('/api/v2/categories', 'GET');
        $publicRes = $middleware->handle($publicReq, $okJson, 900);
        $this->assertSame('public,max-age=900', $publicRes->headers->get('X-LiteSpeed-Cache-Control'));
        $this->assertStringContainsString('public', (string) $publicRes->headers->get('Cache-Control'));
        $this->assertStringContainsString('s-maxage=900', (string) $publicRes->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('private', (string) $publicRes->headers->get('Cache-Control'));

        foreach ([
            Request::create('/api/v2/categories', 'POST'),
            Request::create('/api/v2/categories', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer token']),
            Request::create('/api/v2/categories', 'GET', [], [], [], ['HTTP_APP_LANGUAGE' => 'am']),
            Request::create('/api/v2/categories', 'GET', [], [], [], ['HTTP_CURRENCY_CODE' => 'USD']),
            Request::create('/api/v2/categories', 'GET', [], ['kirb_gebeya_session' => 'abc']),
        ] as $bypassReq) {
            $bypassRes = $middleware->handle($bypassReq, $okJson, 900);
            $this->assertNull($bypassRes->headers->get('X-LiteSpeed-Cache-Control'));
        }

        $rejectedRes = $middleware->handle(
            Request::create('/api/v2/categories', 'GET'),
            fn () => response()->json(['result' => false, 'message' => 'Request not found!'], 200),
            900
        );
        $this->assertNull($rejectedRes->headers->get('X-LiteSpeed-Cache-Control'));
    }

    public function test_cron_tick_command_runs_cleanly()
    {
        $this->artisan('kirb:cron-tick')->assertExitCode(0);
    }

    public function test_redis_database_config_supports_configurable_client_and_split_dbs()
    {
        $dbConfig = require base_path('config/database.php');
        $redis = $dbConfig['redis'] ?? [];

        $this->assertContains($redis['client'] ?? null, ['predis', 'phpredis']);
        $this->assertArrayHasKey('default', $redis);
        $this->assertArrayHasKey('cache', $redis);
        $this->assertNotSame(
            (string) ($redis['default']['database'] ?? '0'),
            (string) ($redis['cache']['database'] ?? '1')
        );
    }
}
