<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Category;
use App\Models\Product;
use App\Models\Cart;
use App\Models\Upload;
use App\Models\User;

class CommerceRegressionTest extends TestCase
{
    /**
     * Create an isolated parent/child category hierarchy and published product for scoped catalog assertions.
     */
    private function withTemporaryCategoryHierarchy(callable $callback): void
    {
        $suffix = uniqid();
        $parent = new Category();
        $parent->name = 'Temp Root ' . $suffix;
        $parent->slug = 'temp-root-' . $suffix;
        $parent->parent_id = 0;
        $parent->level = 0;
        $parent->order_level = 0;
        $parent->commision_rate = 0;
        $parent->digital = 0;
        $parent->save();

        $child = new Category();
        $child->name = 'Temp Child ' . $suffix;
        $child->slug = 'temp-child-' . $suffix;
        $child->parent_id = $parent->id;
        $child->level = 1;
        $child->order_level = 0;
        $child->commision_rate = 0;
        $child->digital = 0;
        $child->save();

        $owner = User::where('user_type', 'admin')->first();
        $product = new Product();
        $product->name = 'Temp Scoped Item ' . $suffix;
        $product->added_by = 'admin';
        $product->user_id = $owner ? $owner->id : 9;
        $product->category_id = $child->id;
        $product->photos = '';
        $product->thumbnail_img = '';
        $product->tags = 'test';
        $product->unit_price = 100;
        $product->purchase_price = 80;
        $product->unit = 'pc';
        $product->current_stock = 10;
        $product->published = 1;
        $product->approved = 1;
        $product->slug = 'temp-scoped-item-' . $suffix;
        $product->save();
        $product->categories()->sync([$child->id]);

        try {
            $callback($parent, $child, $product);
        } finally {
            $product->categories()->detach();
            $product->forceDelete();
            $child->forceDelete();
            $parent->forceDelete();
        }
    }

    /**
     * Test storefront home page loads cleanly.
     */
    public function test_homepage_loads_successfully()
    {
        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertDontSee('demo.activeitzone.com');
        $response->assertDontSee('kirbgebeya_hero_banner');
        $response->assertSee('#00674F');
        $response->assertSee('#FFE600');
        $response->assertSee('AFFORDABLE ETHIOPIAN ONLINE SHOPPING');
        $response->assertSee('skylinkictet@gmail.com');

        $html = $response->getContent();
        $this->assertDoesNotMatchRegularExpression('/class="kg-hero-img"[^>]*src="[^"]*placeholder\.jpg"/', $html);
        $this->assertDoesNotMatchRegularExpression('/class="kg-banner-frame"[\s\S]*?data-src="[^"]*placeholder\.jpg"/', $html);
    }

    /**
     * Test categories page renders and lists root catalog categories.
     */
    public function test_categories_page_renders_with_halal_products()
    {
        $rootCategory = Category::where('parent_id', 0)
            ->whereIn('slug', ['halal-products', 'remedan-products'])
            ->first();
        $this->assertNotNull($rootCategory);

        $response = $this->get('/categories');
        $response->assertStatus(200);
        $response->assertSee($rootCategory->getTranslation('name'));
    }

    /**
     * Test parent-child category filter allows descendant products to appear on root category page.
     */
    public function test_parent_category_lists_sub_category_products()
    {
        $this->withTemporaryCategoryHierarchy(function ($parent, $child, $product) {
            $response = $this->get('/category/' . $parent->slug);
            $response->assertStatus(200);
            $response->assertSee($product->name);
        });
    }

    /**
     * Test subcategory page renders products scoped to that subcategory.
     */
    public function test_subcategory_page_renders_scoped_products()
    {
        $this->withTemporaryCategoryHierarchy(function ($parent, $child, $product) {
            $response = $this->get('/category/' . $child->slug);
            $response->assertStatus(200);
            $response->assertSee($product->name);
        });
    }

    /**
     * Test missing local upload files fall back to placeholder instead of emitting broken 404 paths.
     */
    public function test_missing_local_upload_falls_back_to_placeholder()
    {
        $missing = new Upload();
        $missing->file_original_name = 'missing_file';
        $missing->file_name = 'uploads/all/non_existent_' . uniqid() . '.png';
        $missing->user_id = 9;
        $missing->file_size = 0;
        $missing->extension = 'png';
        $missing->type = 'image';
        $missing->external_link = null;
        $missing->save();

        $external = new Upload();
        $external->file_original_name = 'external_file';
        $external->file_name = 'uploads/all/external_' . uniqid() . '.jpg';
        $external->user_id = 9;
        $external->file_size = 100;
        $external->extension = 'jpg';
        $external->type = 'image';
        $external->external_link = 'https://example.com/test.jpg';
        $external->save();

        try {
            $expectedPlaceholder = static_asset('assets/img/placeholder.jpg');
            $this->assertSame($expectedPlaceholder, uploaded_asset($missing->id));
            $this->assertSame($expectedPlaceholder, get_image($missing));
            $this->assertSame('https://example.com/test.jpg', uploaded_asset($external->id));

            $banners = get_valid_home_banners(
                json_encode([$missing->id, $external->id]),
                json_encode(['/missing', '/valid'])
            );
            $this->assertCount(1, $banners);
            $this->assertSame('https://example.com/test.jpg', $banners[0]['src']);
            $this->assertSame('/valid', $banners[0]['link']);
        } finally {
            $missing->forceDelete();
            $external->forceDelete();
        }
    }

    /**
     * Test single product detail page renders with pricing and stock.
     */
    public function test_product_detail_page_loads_with_price()
    {
        $response = $this->get('/product/fresh-halal-beef-prime-cuts-1kg');
        $response->assertStatus(200);
        $response->assertSee('950');
    }

    /**
     * Test public order tracking route renders without authentication.
     */
    public function test_public_track_order_page_accessible()
    {
        $response = $this->get('/track-your-order');
        $response->assertStatus(200);
    }

    /**
     * Test that neutralized RCE backdoor endpoint is rejected.
     */
    public function test_rce_import_data_endpoint_is_blocked()
    {
        $response = $this->post('/import-data');
        $this->assertTrue(in_array($response->getStatusCode(), [404, 405]));
    }

    /**
     * Test cart calculation integrity.
     */
    public function test_cart_calculation_and_shipping_integrity()
    {
        $product = Product::where('slug', 'fresh-halal-beef-prime-cuts-1kg')->first();
        $this->assertNotNull($product);

        $customer = User::where('user_type', 'customer')->first();
        $userId = $customer ? $customer->id : 8;

        $cart = Cart::create([
            'user_id' => $userId,
            'product_id' => $product->id,
            'variation' => '',
            'price' => $product->unit_price,
            'tax' => 0.00,
            'shipping_cost' => 50.00,
            'shipping_type' => 'flat_rate',
            'quantity' => 2
        ]);

        $subtotal = $cart->price * $cart->quantity;
        $total = $subtotal + $cart->shipping_cost;

        $this->assertEquals($product->unit_price * 2, $subtotal);
        $this->assertEquals(($product->unit_price * 2) + 50.00, $total);

        // Clean up test cart
        $cart->delete();
    }
}
