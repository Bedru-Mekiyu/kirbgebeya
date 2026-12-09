<?php

namespace App\Http\Middleware;

use Closure;
use Auth;

class IsSeller
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (Auth::check() && Auth::user()->user_type == 'seller'  && !Auth::user()->banned) {
            return $next($request);
        }
        // signed out (e.g. an expired session or a link from an email): go to the seller login and
        // come back here afterwards, instead of a dead-end 404
        if (!Auth::check()) {
            if ($request->expectsJson()) {
                abort(401);
            }
            return redirect()->guest(route('seller.login'));
        }
        abort(404);
    }
}
