<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\OAuthAccessToken;
use App\Services\Identity\IdentityClaims;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The userinfo endpoint: the claims of the access token's account, for the
 * token's entity and scopes.
 */
class UserinfoController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $bearer = (string) $request->bearerToken();

        $token = $bearer === '' ? null : OAuthAccessToken::query()
            ->with(['account', 'entity', 'client'])
            ->find(OAuthAccessToken::hashToken($bearer));

        if ($token === null
            || ! $token->isValid()
            || $token->client === null
            || $token->client->revoked_at !== null
            || $token->account === null
            || $token->entity === null
            || $token->account->membershipFor($token->entity) === null) {
            return response()->json(['error' => 'invalid_token'], 401)
                ->header('WWW-Authenticate', 'Bearer error="invalid_token"');
        }

        return response()->json(IdentityClaims::for($token->account, $token->entity, $token->scopes))
            ->header('Cache-Control', 'no-store');
    }
}
