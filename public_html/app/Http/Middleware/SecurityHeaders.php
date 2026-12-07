<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    /**
     * Append baseline HTTP security headers to responses if not already set.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($response instanceof \Symfony\Component\HttpFoundation\Response) {
            $headers = $response->headers;
            if (!$headers->has('X-Content-Type-Options')) {
                $headers->set('X-Content-Type-Options', 'nosniff');
            }
            if (!$headers->has('X-Frame-Options')) {
                $headers->set('X-Frame-Options', 'SAMEORIGIN');
            }
            if (!$headers->has('Referrer-Policy')) {
                $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
            }
            if (!$headers->has('Permissions-Policy')) {
                $headers->set('Permissions-Policy', 'geolocation=(self), microphone=(), camera=()');
            }
        }

        return $response;
    }
}
