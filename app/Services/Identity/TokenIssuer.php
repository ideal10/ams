<?php

namespace App\Services\Identity;

use App\Models\IdentityAccount;
use App\Models\OAuthAccessToken;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Trades an authorization code for an opaque access token and a signed ID
 * token. The caller has already claimed the code (TokenController marks it
 * consumed in one conditional update, so it is redeemed at most once).
 */
class TokenIssuer
{
    public function __construct(private SigningKey $signingKey) {}

    /**
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string, id_token: string}
     */
    public function issue(OAuthAuthorizationCode $code): array
    {
        $ttl = (int) config('identity.issuer.token_ttl', 3600);
        $plainToken = Str::random(64);
        $now = now();

        OAuthAccessToken::query()->create([
            'id' => OAuthAccessToken::hashToken($plainToken),
            'oauth_client_id' => $code->oauth_client_id,
            'identity_account_id' => $code->identity_account_id,
            'entity_id' => $code->entity_id,
            'authorization_code_id' => $code->getKey(),
            'scopes' => $code->scopes,
            'expires_at' => $now->copy()->addSeconds($ttl),
        ]);

        $claims = array_merge(IdentityClaims::for($code->account, $code->client, $code->scopes), [
            'iss' => IssuerSettings::url(),
            'aud' => $code->oauth_client_id,
            'azp' => $code->oauth_client_id,
            'iat' => $now->getTimestamp(),
            'exp' => $now->getTimestamp() + $ttl,
            'auth_time' => $code->auth_time->getTimestamp(),
            'at_hash' => Jwt::base64UrlEncode(substr(hash('sha256', $plainToken, true), 0, 16)),
        ]);

        if ($code->nonce !== null) {
            $claims['nonce'] = $code->nonce;
        }

        return [
            'access_token' => $plainToken,
            'token_type' => 'Bearer',
            'expires_in' => $ttl,
            'scope' => implode(' ', $code->scopes),
            'id_token' => $this->signingKey->sign($claims),
        ];
    }

    /**
     * The account lost its access: what it was given stops working at once,
     * in one entity's Financiero or everywhere.
     */
    public function revokeFor(IdentityAccount $account, ?string $entityId = null): void
    {
        $issued = fn (Builder $query): Builder => $query
            ->where('identity_account_id', $account->getKey())
            ->when($entityId !== null, fn (Builder $query) => $query->where('entity_id', $entityId)
                ->whereRelation('client', 'product', OAuthClient::PRODUCT_FINANCIERO));

        $issued(OAuthAuthorizationCode::query())->whereNull('consumed_at')->update(['consumed_at' => now()]);
        $issued(OAuthAccessToken::query())->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /**
     * A reused code means it leaked: revoke what was issued with it (RFC 6749 §4.1.2).
     */
    public function revokeIssuedWith(OAuthAuthorizationCode $code): void
    {
        OAuthAccessToken::query()
            ->where('authorization_code_id', $code->getKey())
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }
}
