<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StorefrontImprovementsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app()->forgetInstance('kirb_settings_map');
    }

    private function setting(string $type, ?string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        Cache::forget('business_settings_map');
        app()->forgetInstance('kirb_settings_map');
    }

    private function dom(string $url): \DOMXPath
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $this->get($url)->assertOk()->getContent());

        return new \DOMXPath($dom);
    }

    private function anyProduct(): Product
    {
        return filter_products(Product::where('auction_product', 0))->firstOrFail();
    }

    private function hasClass(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }

    public function test_recommended_keeps_products_even_when_new_products_could_take_them_all(): void
    {
        $this->setting('homepage_select', 'classic');
        $this->setting('best_selling', '0');
        $this->setting('home_categories', '[]');
        $pool = filter_products(Product::query())->limit(12)->get();
        $this->assertCount(12, $pool, 'needs 12 products');
        Cache::put('newest_products', $pool, 60);
        Cache::put('home_recommended_products', $pool, 60);

        $cards = $this->dom('/')->query("//div[@id='section_recommended']//div[" . $this->hasClass('kg-product-grid-item') . ']');

        $this->assertSame(6, $cards->length);
    }

    public function test_reserving_recommended_does_not_take_the_newest_products_off_their_row(): void
    {
        $this->setting('homepage_select', 'classic');
        $this->setting('best_selling', '0');
        $this->setting('home_categories', '[]');
        $pool = filter_products(Product::query())->limit(18)->get();
        $this->assertCount(18, $pool, 'needs 18 products');
        Cache::put('newest_products', $pool, 60);
        Cache::put('home_recommended_products', $pool, 60);

        $page = $this->dom('/');
        $first = $page->evaluate("string((//div[@id='section_newest']//a[contains(@href, '/product/')])[1]/@href)");

        $this->assertSame(route('product', $pool->first()->slug), $first);
        $this->assertGreaterThanOrEqual(6, $page->query("//div[@id='section_recommended']//div[" . $this->hasClass('kg-product-grid-item') . ']')->length);
    }

    public function test_home_never_shows_two_banner_rows_back_to_back(): void
    {
        $this->setting('homepage_select', 'classic');
        $this->setting('best_selling', '1');
        $this->setting('home_categories', json_encode(filter_products(Product::query())->pluck('category_id')->unique()->values()->all()));

        $order = $this->dom('/')->query('//h3 | //*[' . $this->hasClass('aiz-card-box') . '] | //section[' . $this->hasClass('kg-banner-row') . ']');
        $previousWasBanner = false;
        $banners = 0;
        foreach ($order as $node) {
            $isBanner = str_contains($node->getAttribute('class'), 'kg-banner-row');
            $this->assertFalse($isBanner && $previousWasBanner, 'two banner rows are adjacent');
            $previousWasBanner = $isBanner;
            $banners += $isBanner ? 1 : 0;
        }
        $this->assertGreaterThan(0, $banners);
    }

    public function test_category_page_without_meta_title_still_has_a_browser_title_and_canonical(): void
    {
        $category = Category::where('level', 0)->firstOrFail();
        $category->forceFill(['meta_title' => null, 'meta_description' => null])->save();

        $page = $this->dom(route('products.category', $category->slug));

        $this->assertStringContainsString($category->getTranslation('name'), $page->evaluate('string(//title)'));
        $this->assertSame(route('products.category', $category->slug), $page->evaluate("string(//link[@rel='canonical']/@href)"));
    }

    public function test_search_with_no_results_offers_a_way_forward(): void
    {
        $page = $this->dom(route('search', ['keyword' => 'zzzzqqq-nothing']));

        $this->assertStringContainsString('zzzzqqq-nothing', $page->evaluate('string(//title)'));
        $this->assertSame(1, $page->query("//*[@id='kg-no-results']")->length);
        $this->assertGreaterThan(0, $page->query("//*[@id='kg-no-results']//a[contains(@href, '/product/')]")->length);
    }

    public function test_product_page_has_one_h1_and_product_structured_data(): void
    {
        $product = $this->anyProduct();
        $page = $this->dom(route('product', $product->slug));

        $this->assertSame(1, $page->query('//h1')->length);
        $data = json_decode($page->evaluate("string(//script[@type='application/ld+json'])"), true);
        $this->assertSame('Product', $data['@type']);
        $this->assertNotEmpty($data['offers']['price']);
    }

    public function test_product_page_suggests_products_from_the_same_category(): void
    {
        $categoryId = filter_products(Product::query())->select('category_id')->groupBy('category_id')
            ->havingRaw('count(*) > 1')->value('category_id');
        $this->assertNotNull($categoryId, 'needs a category with two products');
        $product = filter_products(Product::where('category_id', $categoryId))->firstOrFail();
        $product->forceFill(['frequently_bought_selection_type' => null])->save();

        $links = $this->dom(route('product', $product->slug))->query("//*[@id='kg-related']//a[contains(@href, '/product/')]");

        $this->assertGreaterThan(0, $links->length);
    }

    public function test_coupon_block_is_hidden_when_there_is_no_active_coupon(): void
    {
        $this->setting('homepage_select', 'classic');
        $this->setting('coupon_system', '1');
        DB::table('coupons')->delete();

        $this->assertStringNotContainsString(route('coupons.all') . '"', $this->get('/')->assertOk()->getContent());
    }

    public function test_auction_page_redirects_home_when_the_addon_is_not_installed(): void
    {
        DB::table('addons')->where('unique_identifier', 'auction')->delete();
        Cache::flush();

        $this->get('/auction-products')->assertRedirect(route('home'));
    }

    public function test_footer_does_not_render_an_empty_quick_links_tab(): void
    {
        $this->setting('widget_one', null);
        $this->setting('widget_one_labels', null);

        $empty = $this->dom('/')->query("//button[" . $this->hasClass('aiz-accordion') . "][normalize-space(.)='']");

        $this->assertSame(0, $empty->length);
    }

    public function test_pages_offer_a_skip_link_a_main_landmark_and_a_named_search_box(): void
    {
        $page = $this->dom('/');

        $this->assertSame(1, $page->query("//main[@id='main-content']")->length);
        $this->assertSame(1, $page->query("//a[@href='#main-content']")->length);
        $this->assertNotSame('', $page->evaluate("string(//input[@id='search']/@aria-label)"));
    }
}
