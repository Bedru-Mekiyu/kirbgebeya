<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SitemapAndRobotsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget('sitemap_xml_v1');
    }

    public function test_sitemap_returns_valid_cached_xml_for_published_products_only()
    {
        $template = Product::firstOrFail();

        $published = $template->replicate();
        $published->name = 'Sitemap Published Item & Co';
        $published->slug = 'sitemap-published-item-' . uniqid();
        $published->published = 1;
        $published->approved = 1;
        $published->save();

        $unpublished = $template->replicate();
        $unpublished->name = 'Sitemap Draft Item';
        $unpublished->slug = 'sitemap-draft-item-' . uniqid();
        $unpublished->published = 0;
        $unpublished->approved = 1;
        $unpublished->save();

        $response = $this->get('/sitemap.xml');
        $response->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $body = $response->getContent();
        $this->assertNotEmpty($body);
        $this->assertStringContainsString($published->slug, $body);
        $this->assertStringNotContainsString($unpublished->slug, $body);

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        $this->assertNotFalse($xml, 'Sitemap response must be valid XML');
        libxml_clear_errors();

        // Second request must be served from cache without hitting the database.
        DB::flushQueryLog();
        DB::enableQueryLog();
        $cachedResponse = $this->get('/sitemap.xml');
        $cachedResponse->assertOk();
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_robots_txt_exposes_crawl_rules_and_sitemap_url()
    {
        $response = $this->get('/robots.txt');
        $response->assertOk();
        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));

        $body = $response->getContent();
        $this->assertStringContainsString('User-agent: *', $body);
        $this->assertStringContainsString('Disallow: /admin', $body);
        $this->assertStringContainsString('Disallow: /checkout', $body);
        $this->assertStringContainsString('Disallow: /search', $body);
        $this->assertStringContainsString('Disallow: /ajax-search', $body);
        $this->assertStringContainsString('Sitemap: ' . url('/sitemap.xml'), $body);
    }
}
