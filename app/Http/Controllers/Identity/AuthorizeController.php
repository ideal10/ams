<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\IdentityAccount;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Services\Identity\IssuerSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The authorization endpoint: authorization code flow with PKCE (S256)
 * only. Every client is first-party, so a signed-in account with a
 * membership for the client's entity gets a code without a consent screen.
 *
 * Errors about the client or its redirect URI are shown on the issuer, never
 * redirected; every other error goes back to the client (RFC 6749 §4.1.2.1).
 */
class AuthorizeController extends Controller
{
    public const SESSION_AUTH_TIME = 'identity.auth_time';

    public const SESSION_JUST_SIGNED_IN = 'identity.just_signed_in';

    public function __invoke(Request $request): Response
    {
        $client = OAuthClient::query()->with('entity')->find((string) $request->query('client_id'));
        $redirectUri = (string) $request->query('redirect_uri');

        if ($client === null || ! $client->isUsable()) {
            return $this->errorPage(__('La aplicación que pidió el ingreso no está registrada.'));
        }

        if ($redirectUri === '' || ! $client->allowsRedirectUri($redirectUri)) {
            return $this->errorPage(__('La dirección de regreso de la aplicación no está registrada.'));
        }

        $state = $request->query('state');

        if ($request->query('response_type') !== 'code') {
            return $this->redirectError($redirectUri, 'unsupported_response_type', 'Only the authorization code flow is supported.', $state);
        }

        $requestedScopes = preg_split('/\s+/', trim((string) $request->query('scope')), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (! in_array('openid', $requestedScopes, true)) {
            return $this->redirectError($redirectUri, 'invalid_scope', 'The openid scope is required.', $state);
        }

        $scopes = array_values(array_intersect(IssuerSettings::supportedScopes(), $requestedScopes));
        $codeChallenge = (string) $request->query('code_challenge');

        if ($request->query('code_challenge_method') !== 'S256' || ! preg_match('/^[A-Za-z0-9_-]{43,128}$/', $codeChallenge)) {
            return $this->redirectError($redirectUri, 'invalid_request', 'PKCE with code_challenge_method S256 is required.', $state);
        }

        $prompts = preg_split('/\s+/', (string) $request->query('prompt'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $guard = Auth::guard('identity');

        // prompt=login: sign in again unless the account just did (the
        // sign-in page sets the flag; each authorization request uses it up).
        $justSignedIn = (bool) $request->session()->pull(self::SESSION_JUST_SIGNED_IN, false);

        if (in_array('login', $prompts, true) && ! $justSignedIn && $guard->check()) {
            $guard->logout();
        }

        /** @var IdentityAccount|null $account */
        $account = $guard->user();

        if ($account === null || ! $account->is_active) {
            if (in_array('none', $prompts, true)) {
                return $this->redirectError($redirectUri, 'login_required', 'The user is not signed in.', $state);
            }

            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('identity.login');
        }

        if ($account->membershipFor($client->entity) === null) {
            return $this->redirectError($redirectUri, 'access_denied', 'The account may not sign in for this entity.', $state);
        }

        $code = Str::random(64);
        $authTime = (int) $request->session()->get(self::SESSION_AUTH_TIME, now()->getTimestamp());

        OAuthAuthorizationCode::query()->create([
            'id' => OAuthAuthorizationCode::hashCode($code),
            'oauth_client_id' => $client->getKey(),
            'identity_account_id' => $account->getKey(),
            'entity_id' => $client->entity_id,
            'redirect_uri' => $redirectUri,
            'scopes' => $scopes,
            'nonce' => $request->filled('nonce') ? Str::limit((string) $request->query('nonce'), 255, '') : null,
            'code_challenge' => $codeChallenge,
            'auth_time' => Carbon::createFromTimestamp($authTime),
            'expires_at' => now()->addSeconds((int) config('identity.issuer.code_ttl', 60)),
        ]);

        return $this->redirectTo($redirectUri, array_filter([
            'code' => $code,
            'state' => $state,
            'iss' => IssuerSettings::url(),
        ], fn (mixed $value): bool => $value !== null));
    }

    private function errorPage(string $message): Response
    {
        return response()->view('identity.error', ['message' => $message], 400);
    }

    private function redirectError(string $redirectUri, string $error, string $description, mixed $state): RedirectResponse
    {
        return $this->redirectTo($redirectUri, array_filter([
            'error' => $error,
            'error_description' => $description,
            'state' => $state,
            'iss' => IssuerSettings::url(),
        ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function redirectTo(string $redirectUri, array $parameters): RedirectResponse
    {
        $separator = str_contains($redirectUri, '?') ? '&' : '?';

        return redirect()->away($redirectUri.$separator.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986));
    }
}
