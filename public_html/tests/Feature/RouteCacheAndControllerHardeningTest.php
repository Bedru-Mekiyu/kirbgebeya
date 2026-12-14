<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RouteCacheAndControllerHardeningTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.system_key' => 'test-system-key']);
    }

    public function test_routes_have_no_duplicate_names_and_route_cache_succeeds()
    {
        $names = [];
        $duplicates = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if ($name === null || $name === '') {
                continue;
            }
            if (isset($names[$name])) {
                $duplicates[] = $name;
            }
            $names[$name] = $route->uri();
        }

        $this->assertSame([], array_values(array_unique($duplicates)), 'Duplicate route names found');

        try {
            $exitCode = Artisan::call('route:cache');
            $this->assertSame(0, $exitCode);
        } finally {
            Artisan::call('route:clear');
        }

        $this->assertSame('/admin/subscribers', route('subscribers.index', [], false));
        $this->assertSame('/admin/reviews', route('reviews.index', [], false));
        $this->assertSame('/admin/categories', route('categories.index', [], false));
        $this->assertSame('/admin/brands', route('brands.index', [], false));
        $this->assertSame('/wishlists', route('wishlists.store', [], false));
        $this->assertSame('/shops', route('shops.index', [], false));
        $this->assertSame('/email/resend', route('verification.resend', [], false));
        $this->assertSame('/password/reset/email/submit', route('password.update', [], false));
        $this->assertSame('/addresses/destroy/1', route('addresses.destroy', 1, false));
        $this->assertSame('/addresses/update/1', route('addresses.update', 1, false));
        $this->assertSame('/api/v2/products/top-from-seller/sample', route('products.topFromSeller', 'sample', false));
    }

    public function test_api_v2_products_search_details_related_and_top_from_seller_work_with_id_or_slug()
    {
        $categoryId = Category::query()->value('id') ?? 1;

        $admin = User::where('user_type', 'admin')->firstOrFail();

        $searchProduct = new Product();
        $searchProduct->name = 'Api Search Item ' . uniqid();
        $searchProduct->added_by = 'admin';
        $searchProduct->user_id = $admin->id;
        $searchProduct->category_id = $categoryId;
        $searchProduct->photos = '';
        $searchProduct->thumbnail_img = '';
        $searchProduct->tags = 'hardening';
        $searchProduct->unit_price = 100;
        $searchProduct->purchase_price = 80;
        $searchProduct->unit = 'pc';
        $searchProduct->current_stock = 5;
        $searchProduct->published = 1;
        $searchProduct->approved = 1;
        $searchProduct->auction_product = 0;
        $searchProduct->slug = 'api-search-item-' . uniqid();
        $searchProduct->save();

        $sellerWithoutShop = User::create([
            'name' => 'API Seller No Shop',
            'email' => 'api-noshop-' . uniqid() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'user_type' => 'seller',
            'banned' => 0,
        ]);

        $product = new Product();
        $product->name = 'Api Hardening Item ' . uniqid();
        $product->added_by = 'seller';
        $product->user_id = $sellerWithoutShop->id;
        $product->category_id = $categoryId;
        $product->photos = '';
        $product->thumbnail_img = '';
        $product->tags = 'hardening';
        $product->unit_price = 100;
        $product->purchase_price = 80;
        $product->unit = 'pc';
        $product->current_stock = 5;
        $product->published = 1;
        $product->approved = 1;
        $product->auction_product = 0;
        $product->slug = 'api-hardening-item-' . uniqid();
        $product->save();

        $headers = ['System-Key' => 'test-system-key'];

        $this->withHeaders($headers)
            ->getJson('/api/v2/products/search?name=' . urlencode($searchProduct->name))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $searchProduct->id);

        $serializedCollection = (new \App\Http\Resources\V2\ProductCollection(collect([$searchProduct])))->toArray(request());
        $this->assertStringEndsWith('/api/v2/products/top-from-seller/' . $searchProduct->id, $serializedCollection['data'][0]['links']['top_from_seller']);

        $this->withHeaders($headers)
            ->getJson('/api/v2/products/' . $product->id)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $product->id);

        $this->withHeaders($headers)
            ->getJson('/api/v2/products/' . $product->slug)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $product->id);

        $this->withHeaders($headers)->getJson('/api/v2/products/related/' . $searchProduct->id)->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v2/products/top-from-seller/' . $searchProduct->id)->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v2/products/category/' . $categoryId)->assertStatus(200);

        $this->withHeaders($headers)->getJson('/api/v2/products/related/nonexistent-slug-999999')->assertStatus(404);
        $this->withHeaders($headers)->getJson('/api/v2/products/top-from-seller/nonexistent-slug-999999')->assertStatus(404);
        $this->withHeaders($headers)->getJson('/api/v2/products/category/nonexistent-cat-999999')->assertStatus(404);
        $this->withHeaders($headers)->getJson('/api/v2/products/brand/nonexistent-brand-999999')->assertStatus(404);
        $this->withHeaders($headers)->postJson('/api/v2/products/variant/price', ['slug' => 'nonexistent-999999'])->assertStatus(404);
    }

    public function test_review_index_guards_malformed_rating_and_store_guards_missing_shop()
    {
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $this->actingAs($admin)
            ->get('/admin/reviews?rating=malformed_without_comma')
            ->assertStatus(200);

        $this->actingAs($admin)
            ->get('/admin/reviews?rating=rating,INVALID_SQL')
            ->assertStatus(200);

        $sellerWithoutShop = User::create([
            'name' => 'Review Seller No Shop',
            'email' => 'review-noshop-' . uniqid() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'user_type' => 'seller',
            'banned' => 0,
        ]);

        $product = new Product();
        $product->name = 'Review Guard Item ' . uniqid();
        $product->added_by = 'seller';
        $product->user_id = $sellerWithoutShop->id;
        $product->category_id = Category::query()->value('id') ?? 1;
        $product->photos = '';
        $product->thumbnail_img = '';
        $product->tags = 'review';
        $product->unit_price = 50;
        $product->purchase_price = 40;
        $product->unit = 'pc';
        $product->current_stock = 3;
        $product->published = 1;
        $product->approved = 1;
        $product->auction_product = 0;
        $product->slug = 'review-guard-item-' . uniqid();
        $product->save();

        $customer = User::where('email', 'customer@example.com')->firstOrFail();

        $this->actingAs($customer)
            ->post(route('reviews.store'), [
                'product_id' => $product->id,
                'rating' => 5,
                'comment' => 'Great product even without seller shop record.',
            ])
            ->assertRedirect();
    }

    public function test_refund_pay_handles_missing_seller_shop_and_blocks_double_refund()
    {
        if (!Schema::hasTable('refund_requests')) {
            $this->markTestSkipped('refund_requests table does not exist.');
        }

        $admin = User::where('user_type', 'admin')->firstOrFail();
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        $initialBalance = (float) $customer->balance;

        $sellerWithoutShop = User::create([
            'name' => 'Refund Seller No Shop',
            'email' => 'refund-noshop-' . uniqid() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'user_type' => 'seller',
            'banned' => 0,
        ]);

        $refund = new RefundRequest();
        $refund->user_id = $customer->id;
        $refund->order_id = 0;
        $refund->order_detail_id = 0;
        $refund->seller_id = $sellerWithoutShop->id;
        $refund->seller_approval = 1;
        $refund->admin_approval = 0;
        $refund->refund_amount = 75.00;
        $refund->reason = 'Test refund guard';
        $refund->refund_status = 0;
        $refund->save();

        $this->actingAs($admin)
            ->post(route('refund_request_money_by_admin'), ['refund_id' => $refund->id])
            ->assertRedirect();

        $customer->refresh();
        $refund->refresh();
        $this->assertEquals(1, (int) $refund->refund_status);
        $this->assertEqualsWithDelta($initialBalance + 75.00, (float) $customer->balance, 0.01);

        // Replay must not credit again
        $this->actingAs($admin)
            ->post(route('refund_request_money_by_admin'), ['refund_id' => $refund->id])
            ->assertRedirect();

        $customer->refresh();
        $this->assertEqualsWithDelta($initialBalance + 75.00, (float) $customer->balance, 0.01);
    }

    public function test_clubpoint_api_guards_missing_table_or_unauthorized_conversion()
    {
        $customer = User::where('email', 'customer@example.com')->firstOrFail();
        // With no rate set the request is refused before the point record is ever looked up.
        \Illuminate\Support\Facades\DB::table('business_settings')->updateOrInsert(['type' => 'club_point_convert_rate'], ['value' => '10']);
        \Illuminate\Support\Facades\Cache::forget('business_settings');

        $this->actingAs($customer, 'sanctum')
            ->withHeaders(['System-Key' => 'test-system-key'])
            ->postJson('/api/v2/clubpoint/convert-into-wallet', ['id' => 999999])
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }
}
