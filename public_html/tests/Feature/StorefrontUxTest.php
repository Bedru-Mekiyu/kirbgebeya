<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StorefrontUxTest extends TestCase
{
    use DatabaseTransactions;

    private function physicalProduct(array $attributes = []): Product
    {
        $product = filter_products(Product::where('auction_product', 0)->where('digital', 0)->whereNull('external_link'))->firstOrFail();
        $product->forceFill($attributes)->save();

        return $product;
    }

    private function setting(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        Cache::forget('business_settings_map');
        app()->forgetInstance('kirb_settings_map');
    }

    private function page(Product $product): string
    {
        return $this->get(route('product', $product->slug))->assertOk()->getContent();
    }

    public function test_product_page_has_a_buy_bar_that_follows_the_shopper(): void
    {
        $this->assertStringContainsString('id="kg-buybar"', $this->page($this->physicalProduct()));
    }

    public function test_delivery_box_states_free_delivery_and_only_enabled_payment_methods(): void
    {
        $this->setting('shipping_type', 'product_wise_shipping');
        $this->setting('cash_payment', '1');
        $this->setting('chapa_payment', '0');
        $html = $this->page($this->physicalProduct(['shipping_type' => 'free', 'cash_on_delivery' => 1]));

        preg_match('/<ul class="kg-facts.*?<\/ul>/s', $html, $box);
        $this->assertNotEmpty($box, 'delivery box missing');
        $this->assertStringContainsString('Free delivery', $box[0]);
        $this->assertStringContainsStringIgnoringCase('Cash on delivery', $box[0]);
        $this->assertStringNotContainsString('Chapa', $box[0]);
    }

    public function test_product_page_does_not_show_the_theme_vendor_refund_badge(): void
    {
        $this->setting('refund_sticker', '');
        $returnable = Schema::hasColumn('products', 'refundable') ? ['refundable' => 1] : [];
        $this->assertStringNotContainsString('refund-sticker.jpg', $this->page($this->physicalProduct($returnable)));
    }

    public function test_home_offers_category_shortcuts(): void
    {
        $this->assertStringContainsString('class="kg-cats', $this->get('/')->assertOk()->getContent());
    }

    public function test_recommended_grid_does_not_repeat_newest_products(): void
    {
        $this->setting('homepage_select', 'classic');
        $same = filter_products(Product::query())->limit(3)->get();
        Cache::put('newest_products', $same, 60);
        Cache::put('home_recommended_products', $same, 60);

        $this->assertStringNotContainsString('class="kg-product-grid"', $this->get('/')->assertOk()->getContent());
    }

    public function test_home_shows_each_product_in_only_one_section(): void
    {
        $this->setting('homepage_select', 'classic');
        $this->setting('best_selling', '1');
        $categoryIds = filter_products(Product::query())->pluck('category_id')->unique()->values()->all();
        $this->setting('home_categories', json_encode($categoryIds));
        Cache::flush();

        $dom = new \DOMDocument();
        @$dom->loadHTML($this->get('/')->assertOk()->getContent());
        $xpath = new \DOMXPath($dom);

        $seenIn = [];
        $repeats = [];
        foreach (['featured', 'best_selling', 'newest', 'recommended', 'home_categories'] as $section) {
            $links = [];
            foreach ($xpath->query("//div[@id='section_{$section}']//a[contains(@href, '/product/')]") as $link) {
                $links[$link->getAttribute('href')] = true;
            }
            foreach (array_keys($links) as $href) {
                if (isset($seenIn[$href])) {
                    $repeats[] = basename($href) . ": {$seenIn[$href]} + {$section}";
                }
                $seenIn[$href] = $section;
            }
        }

        $this->assertNotEmpty($seenIn, 'no products rendered');
        $this->assertSame([], $repeats);
    }

    public function test_header_offers_only_one_seller_entry(): void
    {
        $this->setting('vendor_system_activation', '1');
        $this->setting('header_menu_labels', '["Home","Be a Seller"]');
        $this->setting('header_menu_links', '["http:\\/\\/domain.com","http:\\/\\/domain.com\\/shops\\/create"]');
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Seller Login', $html);
        $this->assertDoesNotMatchRegularExpression('/header_menu_links[^>]*>\s*Be a Seller/i', $html);
        $this->assertDoesNotMatchRegularExpression('#href="[^"]*/shops/create"[^>]*header_menu_links#', $html);
    }
}
