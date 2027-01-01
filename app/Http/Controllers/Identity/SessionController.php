<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\IdentityAccount;
use App\Models\OAuthClient;
use App\Services\Identity\ClientNetwork;
use App\Services\Identity\IssuerSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Signing in to (and out of) the issuer with a central identity account:
 * email and password, five attempts a minute per email and network. Blade pages
 * with the Site's look (resources/css/identity.css), no Inertia.
 */
class SessionController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        return self::account($request) !== null
            ? redirect()->intended(IssuerSettings::url())
            : view('identity.login', [
                'continuingTo' => ($client = self::intendedClient($request)) === null ? null : $client->productLabel().' · '.$client->entity->name,
            ]);
    }

    /**
     * The application that sent the person here to sign in, if any.
     */
    public static function intendedClient(Request $request): ?OAuthClient
    {
        $intended = (string) $request->session()->get('url.intended', '');
        parse_str((string) parse_url($intended, PHP_URL_QUERY), $query);
        $clientId = $query['client_id'] ?? null;

        if (! is_string($clientId) || $clientId === '') {
            return null;
        }

        $client = OAuthClient::query()->with('entity')->find($clientId);

        return $client?->isUsable() ? $client : null;
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $email = mb_strtolower(trim($credentials['email']));
        $throttleKey = 'identity-login:'.Str::transliterate($email.'|'.ClientNetwork::of($request));

        // Counted before checking, so tries sent together cannot all pass.
        if (RateLimiter::hit($throttleKey) > 5) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
            ]);
        }

        $guard = Auth::guard('identity');

        // The address as it is: the database also takes other ways of writing
        // it ("anⓐ@"), and each one would be five more tries.
        $exactly = fn (Builder $query) => $query->whereRaw('BINARY email = ?', [$email]);

        if (! $guard->attempt(['email' => $email, 'exactly' => $exactly, 'password' => $credentials['password'], 'is_active' => true])) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($throttleKey);

        /** @var IdentityAccount $account */
        $account = $guard->user();
        self::signIn($request, $account);

        return redirect()->intended(IssuerSettings::url());
    }

    public function destroy(Request $request): RedirectResponse
    {
        self::signOut($request);

        return redirect()->route('identity.login');
    }

    /**
     * Starts the issuer's session of an account the guard just let in.
     */
    public static function signIn(Request $request, IdentityAccount $account): void
    {
        $request->session()->regenerate();
        $request->session()->put(AuthorizeController::SESSION_AUTH_TIME, now()->getTimestamp());
        $request->session()->put(AuthorizeController::SESSION_JUST_SIGNED_IN, true);
        $account->forceFill(['last_login_at' => now()])->save();
    }

    /**
     * The signed-in account, or null. A session that began before the
     * account's last password change, or of an account that is no longer
     * active, ends here: changing the password closes the other sessions.
     */
    public static function account(Request $request): ?IdentityAccount
    {
        /** @var IdentityAccount|null $account */
        $account = Auth::guard('identity')->user();

        if ($account === null) {
            return null;
        }

        $signedInAt = (int) $request->session()->get(AuthorizeController::SESSION_AUTH_TIME, 0);

        if ($account->is_active && ($account->password_changed_at === null || $signedInAt >= $account->password_changed_at->getTimestamp())) {
            return $account;
        }

        self::signOut($request);

        return null;
    }

    public static function signOut(Request $request): void
    {
        Auth::guard('identity')->logout();
        $request->session()->forget([AuthorizeController::SESSION_AUTH_TIME, AuthorizeController::SESSION_JUST_SIGNED_IN, EntityAccessController::SESSION_CAME_FROM]);
        $request->session()->regenerateToken();
    }
}
