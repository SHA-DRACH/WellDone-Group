<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Navigation;
use App\Support\Qr;
use App\Support\Totp;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Two-step sign-in: answering the challenge, and setting it up. */
class TwoFactorController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    // ----------------------------------------------------------- Challenge

    public function challenge(Request $request): View|RedirectResponse
    {
        if ($this->passed($request) || ! $request->user()->hasTwoFactor()) {
            return redirect()->to(Navigation::homeRouteFor($request->user()));
        }

        return view('auth.two-factor.challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Enter the code.']);
        $key = 'two-factor:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, (int) config('security.two_factor_attempts'))) {
            return $this->startAgain($request);
        }

        // Counted before checking, so parallel guesses cannot slip past the limit.
        RateLimiter::hit($key, 900);

        if (! $user->hasTwoFactor() || ! $user->passesTwoFactor($data['code'])) {
            activity('security')->causedBy($user)->event('two-factor-failed')->log('Wrong two-step sign-in code');

            if (RateLimiter::tooManyAttempts($key, (int) config('security.two_factor_attempts'))) {
                return $this->startAgain($request);
            }

            throw ValidationException::withMessages(['code' => 'That code is not right, or has already been used. Try the next one.']);
        }

        RateLimiter::clear($key);
        $this->markPassed($request, $user);

        return redirect()->intended(Navigation::homeRouteFor($user));
    }

    // ------------------------------------------------------------ Settings

    public function settings(Request $request): View
    {
        $user = $request->user();

        return view('auth.two-factor.settings', [
            'user' => $user,
            'enabled' => $user->hasTwoFactor(),
            'required' => $user->mustUseTwoFactor(),
            'pending' => ! $user->hasTwoFactor() && filled($user->two_factor_secret),
            'qr' => ! $user->hasTwoFactor() && filled($user->two_factor_secret)
                ? Qr::dataUri(Totp::uri($user->two_factor_secret, $user->email, setting('company.name', config('app.name'))))
                : null,
            'remaining' => count($user->two_factor_recovery_codes ?? []),
            'home' => Navigation::homeRouteFor($user),
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);
        abort_if($request->user()->hasTwoFactor(), 409, 'Two-step sign-in is already on.');

        $request->user()->beginTwoFactor();

        return redirect()->route('two-factor.settings');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasTwoFactor(), 409);

        $code = preg_replace('/\s+/', '', (string) $request->input('code'));
        $codes = $user->confirmTwoFactor($code);

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone is set automatically, then try the next code.']);
        }

        $this->markPassed($request, $user);
        activity('security')->causedBy($user)->event('two-factor-on')->log('Turned on two-step sign-in');

        return redirect()->route('two-factor.settings')
            ->with('recovery_codes', $codes)
            ->with('status', 'Two-step sign-in is on.');
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);
        abort_unless($request->user()->hasTwoFactor(), 409);

        return redirect()->route('two-factor.settings')
            ->with('recovery_codes', $request->user()->replaceRecoveryCodes())
            ->with('status', 'New recovery codes created. The old ones no longer work.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->mustUseTwoFactor(), 403, 'Two-step sign-in is required for staff accounts.');
        $this->confirmPassword($request);

        $user->clearTwoFactor();
        activity('security')->causedBy($user)->event('two-factor-off')->log('Turned off two-step sign-in');

        return redirect()->route('two-factor.settings')->with('status', 'Two-step sign-in is off.');
    }

    // ------------------------------------------------------------- Helpers

    /**
     * An account linked to Google may have no password it knows, so once
     * two-step sign-in is on it is asked for a code instead.
     */
    protected function confirmPassword(Request $request): void
    {
        if (! $request->user()->usesSocialLogin()) {
            $request->validate(['current_password' => ['required', 'current_password']], [
                'current_password.current_password' => 'That is not your current password.',
            ]);

            return;
        }

        if ($request->user()->hasTwoFactor() && ! $request->user()->passesTwoFactor((string) $request->input('current_code'))) {
            throw ValidationException::withMessages(['current_code' => 'That code is not right, or has already been used.']);
        }
    }

    protected function passed(Request $request): bool
    {
        return $request->session()->get(User::TWO_FACTOR_SESSION) === $request->user()->getKey();
    }

    protected function markPassed(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $request->session()->put(User::TWO_FACTOR_SESSION, $user->getKey());
    }

    protected function startAgain(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => 'Too many wrong codes. Wait 15 minutes, then sign in again.',
        ]);
    }
}
