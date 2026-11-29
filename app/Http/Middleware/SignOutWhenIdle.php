<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a person out after `security.idle_minutes` without activity.
 *
 * Decided on the server: the browser shows a warning and leaves the page, but
 * a closed laptop or a switched-off script cannot keep a session alive.
 */
class SignOutWhenIdle
{
    private const KEY = 'security.last_activity';

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $limit = max(1, (int) config('security.idle_minutes')) * 60;
        $last = $request->session()->get(self::KEY);

        // A "remember me" cookie from before this rule would otherwise walk
        // straight back in after any length of time.
        $expired = $last === null ? Auth::viaRemember() : now()->getTimestamp() - $last > $limit;

        if ($expired) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'You have been signed out after a period of inactivity.'], 401);
            }

            return redirect()->route('login')->with('status',
                'You were signed out after '.config('security.idle_minutes').' minutes of inactivity. Please sign in again.');
        }

        $request->session()->put(self::KEY, now()->getTimestamp());

        return $next($request);
    }
}
