<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\IdentityAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * "¿Olvidó su contraseña?" on the issuer: the mail with a link to create or
 * change the central password (the `identity_accounts` broker).
 *
 * - An account without a password (never set, nothing copied from Office)
 *   gets the link after its email alone.
 * - An account with a password first confirms it, so knowing an address is
 *   not enough to send mail to it.
 * - An unknown or inactive email lands on the same "revise su correo" page as
 *   a sent link, and nothing is sent.
 */
class PasswordRecoveryController extends Controller
{
    public const SESSION_EMAIL = 'identity.recovery_email';

    private const BROKER = 'identity_accounts';

    public function create(): View
    {
        return view('identity.password.forgot');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $account = $this->activeAccount($email);

        if ($account?->hasPassword()) {
            $request->session()->put(self::SESSION_EMAIL, $email);

            return to_route('identity.password.confirm');
        }

        if ($account !== null) {
            $this->sendLink($email);
        }

        return $this->sent($request);
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_EMAIL);

        return is_string($email)
            ? view('identity.password.confirm', ['email' => $email])
            : to_route('identity.password.request');
    }

    public function confirmStore(Request $request): RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_EMAIL);

        if (! is_string($email)) {
            return to_route('identity.password.request');
        }

        $request->validate(['password' => ['required', 'string']]);

        $throttleKey = 'identity-recovery:'.Str::transliterate($email.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'password' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
            ]);
        }

        $account = $this->activeAccount($email);

        if ($account === null || ! Hash::check((string) $request->input('password'), (string) $account->getAuthPassword())) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages(['password' => __('La contraseña no coincide con la de la cuenta.')]);
        }

        RateLimiter::clear($throttleKey);
        $this->sendLink($email);

        return $this->sent($request);
    }

    /**
     * "Revise su correo": the same page whether or not a link was sent.
     */
    public function sentPage(): View
    {
        return view('identity.password.sent', [
            'expiresInMinutes' => (int) config('auth.passwords.'.self::BROKER.'.expire'),
        ]);
    }

    private function sent(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_EMAIL);

        return to_route('identity.password.sent');
    }

    private function activeAccount(string $email): ?IdentityAccount
    {
        return IdentityAccount::query()->where('email', $email)->where('is_active', true)->first();
    }

    /**
     * The broker's own throttle (one link a minute per account) is not
     * reported: the person sees the same page either way.
     */
    private function sendLink(string $email): void
    {
        Password::broker(self::BROKER)->sendResetLink(['email' => $email]);
    }
}
