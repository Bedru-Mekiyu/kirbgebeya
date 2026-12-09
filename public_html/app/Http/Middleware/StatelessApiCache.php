<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StatelessApiCache
{
    /**
     * Emit LSCache and public CDN Cache-Control headers on unauthenticated,
     * default-locale/default-currency read-only catalog API responses.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  int|string  $ttl
     * @return mixed
     */
    public function handle(Request $request, Closure $next, $ttl = 120)
    {
        $response = $next($request);

        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $response;
        }

        if (!method_exists($response, 'getStatusCode') || $response->getStatusCode() !== 200) {
            return $response;
        }

        if (
            $request->headers->has('Authorization')
            || $request->headers->has('App-Language')
            || $request->headers->has('Currency-Code')
            || $request->cookies->count() > 0
            || Auth::hasUser()
        ) {
            return $response;
        }

        $hasQueuedCookies = app()->resolved('cookie') && !empty(app('cookie')->getQueuedCookies());
        $hasSetCookie = method_exists($response, 'headers') && $response->headers->has('Set-Cookie');
        if ($hasQueuedCookies || $hasSetCookie) {
            return $response;
        }

        $content = method_exists($response, 'getContent') ? (string) $response->getContent() : '';
        if (strpos($content, '"Request not found!"') !== false) {
            return $response;
        }

        $ttlSeconds = max(30, (int) $ttl);
        $response->headers->set('X-LiteSpeed-Cache-Control', 'public,max-age=' . $ttlSeconds);
        $response->headers->set('Cache-Control', "public, max-age=0, s-maxage={$ttlSeconds}, must-revalidate");
        $response->headers->set('Vary', 'Accept-Encoding, App-Language, Currency-Code');

        return $response;
    }
}
