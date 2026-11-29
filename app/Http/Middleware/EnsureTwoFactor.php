<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-step sign-in, enforced on every request rather than inside one login
 * form. There are several ways into a session — password, Google, a reset
 * link, an emailed code — and all of them end here.
 */
class EnsureTwoFactor
{
    /** Open to somebody who has given a password but not yet a code. */
    protected array $challenge = ['two-factor.challenge', 'two-factor.verify', 'logout', 'logout.confirm'];

    /** Open to staff who have not set it up yet. */
    protected array $setup = ['two-factor.*', 'logout', 'logout.confirm', 'password.change', 'password.change.update', 'session.ping'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($user->hasTwoFactor()) {
            $passed = $request->session()->get(User::TWO_FACTOR_SESSION) === $user->getKey();

            return $passed || $request->routeIs($this->challenge)
                ? $next($request)
                : $this->send($request, 'two-factor.challenge');
        }

        // Dashboards only: the public website stays readable while setting up.
        if ($user->mustUseTwoFactor()
            && ! $user->must_change_password
            && $request->routeIs('admin.*', 'portal.*', 'home')
            && ! $request->routeIs($this->setup)) {
            return $this->send($request, 'two-factor.settings');
        }

        return $next($request);
    }

    protected function send(Request $request, string $route): Response
    {
        if ($request->expectsJson()) {
            abort(403, 'Two-step sign-in is required.');
        }

        if ($request->isMethod('GET') && $route === 'two-factor.challenge') {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route($route);
    }
}
