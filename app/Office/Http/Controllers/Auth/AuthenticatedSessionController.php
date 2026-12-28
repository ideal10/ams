<?php

namespace App\Office\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Identity\IssuerSettings;
use App\Services\Identity\OfficeIdentityClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Office's sign-in. While the entity signs in through IDEAL.10
 * (OfficeIdentityClient) it goes straight to the issuer
 * (IdentitySignInController): whoever already has a session there comes back
 * signed in, anyone else gets the issuer's login. Passwords are refused here.
 */
class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page. A failed IDEAL.10 sign-in shows what happened
     * instead of starting another one, which could go on forever.
     */
    public function create(Request $request): Response|SymfonyResponse
    {
        if (OfficeIdentityClient::current() === null) {
            return Inertia::render('auth/Login');
        }

        if ($request->query(IdentitySignInController::FAILED_PARAMETER) === IdentitySignInController::FAILED_VALUE) {
            return Inertia::render('auth/IdentitySignIn', [
                'signInUrl' => route('office.sso.redirect'),
                'otherAccountUrl' => route('office.sso.redirect', ['prompt' => 'login']),
                'forgotPasswordUrl' => route('identity.password.request'),
            ]);
        }

        // A full visit also for an Inertia request: the issuer is on another host.
        return Inertia::location(route('office.sso.redirect'));
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(Request $request): RedirectResponse
    {
        if (OfficeIdentityClient::current() !== null) {
            return IdentitySignInController::failed(__('Esta entidad ingresa con su cuenta IDEAL.10.'));
        }

        $validated = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
            'remember' => 'nullable|boolean',
        ]);

        if (! Auth::guard('office')->attempt([
            'username' => $validated['username'],
            'password' => $validated['password'],
        ], $validated['remember'] ?? false)) {
            return back()->with('office.error', 'The provided credentials do not match our records');
        }

        $request->session()->regenerate();

        return to_route('office.root');
    }

    /**
     * Destroy an authenticated session. Signed in through IDEAL.10, the
     * issuer's session ends too (RP-initiated logout) and comes back to the
     * login page when that URI is registered for the client.
     */
    public function destroy(Request $request): RedirectResponse|SymfonyResponse
    {
        Auth::guard('office')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $client = OfficeIdentityClient::current();

        if ($client !== null) {
            return Inertia::location(IssuerSettings::endpoint('oauth/logout').'?'.http_build_query([
                'client_id' => $client->getKey(),
                'post_logout_redirect_uri' => route('office.login'),
            ], '', '&', PHP_QUERY_RFC3986));
        }

        return to_route('office.login')->with('office.success', 'Logged out');
    }
}
