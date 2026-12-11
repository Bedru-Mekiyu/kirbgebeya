<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Guards the routes of an optional addon (POS, delivery boy, OTP, ...).
 *
 * Addon route files are always loaded, so their pages stay reachable by URL even when the
 * addon is not installed; they then crash on missing tables or views (HTTP 500). With this
 * middleware they answer with a clear "not installed" message instead. Route names stay
 * registered, so route('...') calls elsewhere keep working.
 *
 * Usage: ->middleware('addon:pos_system')
 */
class EnsureAddonActive
{
    public function handle(Request $request, Closure $next, string $identifier)
    {
        if (addon_is_activated($identifier)) {
            return $next($request);
        }

        $message = translate('This feature is not installed on this store.');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['result' => false, 'message' => $message], 404);
        }

        flash($message)->warning();

        $user = $request->user();
        if ($user && in_array($user->user_type, ['admin', 'staff'])) {
            return redirect()->route('admin.dashboard');
        }
        if ($user && $user->user_type === 'seller') {
            return redirect()->route('seller.dashboard');
        }
        return redirect()->route('home');
    }
}
