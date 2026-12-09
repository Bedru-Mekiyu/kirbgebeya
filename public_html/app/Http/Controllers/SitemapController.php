<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SitemapController extends Controller
{
    private const CACHE_KEY = 'sitemap_xml_v1';
    private const CACHE_TTL_SECONDS = 3600;

    /**
     * Serve a cached XML sitemap of published storefront entities.
     */
    public function sitemap(): Response
    {
        $xml = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function () {
            return $this->buildSitemapXml();
        });

        return response($xml, 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * Serve dynamic robots.txt with crawl rules and sitemap URL.
     */
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /seller',
            'Disallow: /cart',
            'Disallow: /checkout',
            'Disallow: /dashboard',
            'Disallow: /profile',
            'Disallow: /purchase_history',
            'Disallow: /wallet',
            'Disallow: /wishlists',
            'Disallow: /search',
            'Disallow: /ajax-search',
            'Disallow: /compare',
            'Disallow: /product/variant-price',
            'Disallow: /category/nav-element-list',
            'Sitemap: ' . url('/sitemap.xml'),
        ];

        return response(implode("\n", $lines) . "\n", 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    private function buildSitemapXml(): string
    {
        $entries = [];
        $today = now()->toAtomString();

        $staticRoutes = [
            ['name' => 'home', 'priority' => '1.0', 'changefreq' => 'daily'],
            ['name' => 'categories.all', 'priority' => '0.8', 'changefreq' => 'weekly'],
            ['name' => 'brands.all', 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['name' => 'sellers', 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['name' => 'todays-deal', 'priority' => '0.8', 'changefreq' => 'daily'],
            ['name' => 'flash-deals', 'priority' => '0.8', 'changefreq' => 'daily'],
            ['name' => 'blog', 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['name' => 'terms', 'priority' => '0.4', 'changefreq' => 'monthly'],
            ['name' => 'privacypolicy', 'priority' => '0.4', 'changefreq' => 'monthly'],
            ['name' => 'returnpolicy', 'priority' => '0.4', 'changefreq' => 'monthly'],
            ['name' => 'supportpolicy', 'priority' => '0.4', 'changefreq' => 'monthly'],
            ['name' => 'sellerpolicy', 'priority' => '0.4', 'changefreq' => 'monthly'],
        ];

        foreach ($staticRoutes as $item) {
            $entries[] = $this->formatUrlNode(route($item['name']), $today, $item['changefreq'], $item['priority']);
        }

        $this->appendEntityNodes(
            $entries,
            DB::table('categories')->select('slug', 'updated_at')->whereNotNull('slug')->where('slug', '!=', '')->orderBy('id')->get(),
            fn ($row) => route('products.category', $row->slug),
            'weekly',
            '0.8'
        );

        $this->appendEntityNodes(
            $entries,
            DB::table('brands')->select('slug', 'updated_at')->whereNotNull('slug')->where('slug', '!=', '')->orderBy('id')->get(),
            fn ($row) => route('products.brand', $row->slug),
            'weekly',
            '0.6'
        );

        $this->appendEntityNodes(
            $entries,
            DB::table('products')
                ->select('slug', 'updated_at')
                ->where('published', 1)
                ->where('approved', 1)
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                ->orderByDesc('updated_at')
                ->limit(10000)
                ->get(),
            fn ($row) => route('product', $row->slug),
            'daily',
            '0.9'
        );

        $this->appendEntityNodes(
            $entries,
            DB::table('shops')
                ->select('slug', 'updated_at')
                ->where('verification_status', 1)
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                ->orderBy('id')
                ->get(),
            fn ($row) => route('shop.visit', $row->slug),
            'weekly',
            '0.7'
        );

        $this->appendEntityNodes(
            $entries,
            DB::table('blogs')
                ->select('slug', 'updated_at')
                ->whereNull('deleted_at')
                ->where('status', 1)
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                ->orderByDesc('updated_at')
                ->get(),
            fn ($row) => route('blog.details', $row->slug),
            'weekly',
            '0.6'
        );

        $this->appendEntityNodes(
            $entries,
            DB::table('pages')
                ->select('slug', 'updated_at')
                ->where('type', 'custom_page')
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                ->orderBy('id')
                ->get(),
            fn ($row) => route('custom-pages.show_custom_page', $row->slug),
            'monthly',
            '0.5'
        );

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
            . implode("\n", $entries) . "\n"
            . "</urlset>\n";
    }

    private function appendEntityNodes(array &$entries, iterable $rows, callable $urlResolver, string $changefreq, string $priority): void
    {
        foreach ($rows as $row) {
            $lastmod = !empty($row->updated_at) ? Carbon::parse($row->updated_at)->toAtomString() : null;
            $entries[] = $this->formatUrlNode($urlResolver($row), $lastmod, $changefreq, $priority);
        }
    }

    private function formatUrlNode(string $loc, ?string $lastmod, string $changefreq, string $priority): string
    {
        $escapedLoc = htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $node = "  <url>\n    <loc>{$escapedLoc}</loc>\n";
        if ($lastmod !== null) {
            $escapedLastmod = htmlspecialchars($lastmod, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $node .= "    <lastmod>{$escapedLastmod}</lastmod>\n";
        }
        $node .= "    <changefreq>{$changefreq}</changefreq>\n";
        $node .= "    <priority>{$priority}</priority>\n  </url>";

        return $node;
    }
}
