<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\IdentityAccount;
use App\Services\Identity\IssuerSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Signing in to (and out of) the issuer with a central identity account:
 * email and password, five attempts a minute per email and IP. A plain
 * Blade page, so the issuer needs no frontend bundle.
 */
class SessionController extends Controller
{
    /**
     * The issuer's root: who is signed in, or the sign-in page.
     */
    public function home(): View|RedirectResponse
    {
        $account = Auth::guard('identity')->user();

        return $account === null
            ? redirect()->route('identity.login')
            : view('identity.home', ['account' => $account]);
    }

    public function create(): View|RedirectResponse
    {
        return Auth::guard('identity')->check()
            ? redirect()->intended(IssuerSettings::url())
            : view('identity.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $email = mb_strtolower(trim($credentials['email']));
        $throttleKey = 'identity-login:'.Str::transliterate($email.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
            ]);
        }

        $guard = Auth::guard('identity');

        if (! $guard->attempt(['email' => $email, 'password' => $credentials['password'], 'is_active' => true])) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->put(AuthorizeController::SESSION_AUTH_TIME, now()->getTimestamp());
        $request->session()->put(AuthorizeController::SESSION_JUST_SIGNED_IN, true);

        /** @var IdentityAccount $account */
        $account = $guard->user();
        $account->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(IssuerSettings::url());
    }

    public function destroy(Request $request): RedirectResponse
    {
        self::signOut($request);

        return redirect()->route('identity.login');
    }

    public static function signOut(Request $request): void
    {
        Auth::guard('identity')->logout();
        $request->session()->forget([AuthorizeController::SESSION_AUTH_TIME, AuthorizeController::SESSION_JUST_SIGNED_IN]);
        $request->session()->regenerateToken();
    }
}
