<?php

namespace App\Services\Identity;

use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;

/**
 * Redeems an authorization code for an authenticated client: the checks of
 * the token endpoint (RFC 6749 §4.1.3 and PKCE), then the token response.
 *
 * Shared by the token endpoint (TokenController, for Financiero and other
 * products that call it over HTTP) and by Office signing in through the
 * issuer it runs next to (App\Office\Http\Controllers\Auth\IdentitySignInController),
 * which redeems its code in process instead of calling its own URL.
 */
class AuthorizationCodeGrant
{
    public function __construct(private TokenIssuer $tokens) {}

    /**
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string, id_token: string}
     *
     * @throws InvalidGrant
     */
    public function redeem(OAuthClient $client, string $code, string $redirectUri, string $verifier): array
    {
        $authorizationCode = OAuthAuthorizationCode::query()
            ->with(['account', 'entity'])
            ->find(OAuthAuthorizationCode::hashCode($code));

        if ($authorizationCode === null || $authorizationCode->oauth_client_id !== $client->getKey()) {
            throw new InvalidGrant('The authorization code is not valid.');
        }

        if ($authorizationCode->consumed_at !== null) {
            $this->tokens->revokeIssuedWith($authorizationCode);

            throw new InvalidGrant('The authorization code was already used.');
        }

        if ($authorizationCode->expires_at->isPast()) {
            throw new InvalidGrant('The authorization code expired.');
        }

        if ($authorizationCode->redirect_uri !== $redirectUri) {
            throw new InvalidGrant('redirect_uri does not match the authorization request.');
        }

        if (! preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)
            || ! hash_equals($authorizationCode->code_challenge, Jwt::base64UrlEncode(hash('sha256', $verifier, true)))) {
            throw new InvalidGrant('The PKCE code_verifier does not match.');
        }

        if ($authorizationCode->account === null || $authorizationCode->entity === null
            || $authorizationCode->account->membershipFor($authorizationCode->entity) === null) {
            throw new InvalidGrant('The account may no longer sign in for this entity.');
        }

        // Claim the code in one conditional update so two concurrent
        // requests cannot both redeem it.
        $claimed = OAuthAuthorizationCode::query()
            ->whereKey($authorizationCode->getKey())
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        if ($claimed !== 1) {
            $this->tokens->revokeIssuedWith($authorizationCode);

            throw new InvalidGrant('The authorization code was already used.');
        }

        return $this->tokens->issue($authorizationCode);
    }
}
