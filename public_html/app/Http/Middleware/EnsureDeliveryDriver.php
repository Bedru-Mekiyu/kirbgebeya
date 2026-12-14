<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class EnsureDeliveryDriver
{
    /** Only an active delivery driver, and only while the store has delivery staff switched on. */
    public function handle($request, Closure $next)
    {
        $user = Auth::user();
        abort_unless(delivery_staff_enabled() && $user->user_type === 'delivery_boy' && !$user->banned, 404);

        return $next($request);
    }
}
