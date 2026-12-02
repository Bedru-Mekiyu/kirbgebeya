<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureApiSeller
{
    /**
     * Allow only authenticated, unbanned seller accounts to access Seller API endpoints.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = auth()->user();
        if (!$user || $user->user_type !== 'seller' || $user->banned) {
            return response()->json([
                'result' => false,
                'message' => translate('Unauthorized'),
            ], 403);
        }

        return $next($request);
    }
}
