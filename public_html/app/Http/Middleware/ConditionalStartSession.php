<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;

class ConditionalStartSession extends StartSession
{
    public function handle($request, Closure $next)
    {
        if (!$this->sessionConfigured()) {
            return $next($request);
        }

        if ($this->isStatelessPublicCatalogGet($request)) {
            $request->attributes->set('stateless_public_cache', true);

            $previousDriver = $this->manager->getDefaultDriver();
            $this->manager->setDefaultDriver('null');
            $this->manager->forgetDrivers();

            $ephemeralSession = $this->manager->driver();
            $ephemeralSession->setRequestOnHandler($request);
            $ephemeralSession->start();

            $request->setLaravelSession($ephemeralSession);

            try {
                $response = $next($request);

                $hasQueuedCookies = app()->resolved('cookie') && !empty(app('cookie')->getQueuedCookies());
                $hasSetCookie = method_exists($response, 'headers') && $response->headers->has('Set-Cookie');
                $isAuthenticated = Auth::hasUser() || (app()->runningUnitTests() && Auth::check());

                if (
                    method_exists($response, 'getStatusCode')
                    && $response->getStatusCode() === 200
                    && !$isAuthenticated
                    && !$hasQueuedCookies
                    && !$hasSetCookie
                ) {
                    $path = trim($request->path(), '/');
                    $ttl = $this->resolvePublicCacheTtl($path);
                    $response->headers->set('X-LiteSpeed-Cache-Control', 'public,max-age=' . $ttl);

                    if (in_array($path, ['sitemap.xml', 'robots.txt'], true)) {
                        $response->headers->set('Cache-Control', "public, max-age={$ttl}, s-maxage={$ttl}");
                    } else {
                        $response->headers->set('Cache-Control', "public, max-age=0, s-maxage={$ttl}, must-revalidate");
                    }

                    $response->headers->set('Vary', 'Accept-Encoding');
                }

                return $response;
            } finally {
                $this->manager->forgetDrivers();
                $this->manager->setDefaultDriver($previousDriver);
            }
        }

        return parent::handle($request, $next);
    }

    protected function isStatelessPublicCatalogGet(Request $request): bool
    {
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        $path = trim($request->path(), '/');
        $isStatelessAjaxEndpoint = in_array($path, [
            'ajax-search',
            'category/nav-element-list',
            'product/variant-price',
        ], true);

        if ($request->ajax() && !$isStatelessAjaxEndpoint) {
            $type = (string) $request->query('type', '');
            if (!(strpos($path, 'product/') === 0 && in_array($type, ['query', 'review'], true))) {
                return false;
            }
        }

        if ($request->query->has('product_referral_code') || $request->query->has('referral_code')) {
            return false;
        }

        $sessionCookie = (string) ($this->manager->getSessionConfig()['cookie'] ?? 'laravel_session');
        if ($request->cookies->has($sessionCookie) || $request->cookies->has('XSRF-TOKEN')) {
            return false;
        }

        foreach ($request->cookies->keys() as $cookieKey) {
            if (strpos((string) $cookieKey, 'remember_') === 0) {
                return false;
            }
        }

        if (Auth::hasUser()) {
            return false;
        }

        if (app()->runningUnitTests() && (Auth::check() || !empty($this->manager->driver()->all()))) {
            return false;
        }

        if ($path === '') {
            return true;
        }

        $exactPaths = [
            'search',
            'ajax-search',
            'category/nav-element-list',
            'product/variant-price',
            'flash-deals',
            'todays-deal',
            'brands',
            'categories',
            'sellers',
            'coupons',
            'inhouse',
            'blog',
            'customer-packages',
            'customer-products',
            'seller-policy',
            'return-policy',
            'support-policy',
            'terms',
            'privacy-policy',
            'sitemap.xml',
            'robots.txt',
        ];
        if (in_array($path, $exactPaths, true)) {
            return true;
        }

        foreach (['product/', 'category/', 'brand/', 'flash-deal/', 'shop/', 'blog/', 'customer-product/', 'size-charts-show/', 'mobile-page/'] as $prefix) {
            if (strpos($path, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve LSCache / CDN TTL (seconds) for a stateless public catalog path.
     */
    protected function resolvePublicCacheTtl(string $path): int
    {
        if (in_array($path, [
            'sitemap.xml',
            'robots.txt',
            'seller-policy',
            'return-policy',
            'support-policy',
            'terms',
            'privacy-policy',
        ], true)) {
            return 3600;
        }

        if (in_array($path, [
            'categories',
            'brands',
            'sellers',
            'blog',
            'inhouse',
            'coupons',
            'customer-packages',
        ], true)) {
            return 900;
        }

        foreach (['blog/', 'size-charts-show/', 'mobile-page/'] as $prefix) {
            if (strpos($path, $prefix) === 0) {
                return 900;
            }
        }

        if (in_array($path, [
            'category/nav-element-list',
            'customer-products',
        ], true)) {
            return 300;
        }

        foreach (['category/', 'brand/', 'shop/', 'customer-product/'] as $prefix) {
            if (strpos($path, $prefix) === 0) {
                return 300;
            }
        }

        return 120;
    }
}
