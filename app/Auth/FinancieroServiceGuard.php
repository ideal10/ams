<?php

namespace App\Auth;

use App\Models\FinancieroServiceToken;
use Illuminate\Http\Request;
use Laravel\Sanctum\Events\TokenAuthenticated;
use Laravel\Sanctum\Guard as SanctumGuard;

/**
 * Sanctum guard for the `financiero_service` provider.
 *
 * Identical to Sanctum's own Guard except it resolves tokens via
 * FinancieroServiceToken (forced central connection) instead of the shared
 * Sanctum::$personalAccessTokenModel, which would otherwise be looked up
 * against whichever tenant connection the `tenancy` middleware has already
 * switched the app to by the time this guard runs. See FinancieroServiceToken
 * for the full explanation.
 */
class FinancieroServiceGuard extends SanctumGuard
{
    public function __invoke(Request $request)
    {
        $token = $this->getTokenFromRequest($request);

        if (! $token) {
            return null;
        }

        $accessToken = FinancieroServiceToken::findToken($token);

        if (! $this->isValidAccessToken($accessToken) || ! $this->supportsTokens($accessToken->tokenable)) {
            return null;
        }

        $tokenable = $accessToken->tokenable->withAccessToken($accessToken);

        event(new TokenAuthenticated($accessToken));

        if ($this->trackLastUsedAt) {
            $this->updateLastUsedAt($accessToken);
        }

        return $tokenable;
    }
}
