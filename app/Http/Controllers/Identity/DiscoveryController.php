<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Services\Identity\IssuerSettings;
use App\Services\Identity\SigningKey;
use Illuminate\Http\JsonResponse;

/**
 * OpenID Connect discovery (`/.well-known/openid-configuration`) and the
 * issuer's public keys (JWKS).
 */
class DiscoveryController extends Controller
{
    public function configuration(): JsonResponse
    {
        return response()->json([
            'issuer' => IssuerSettings::url(),
            'authorization_endpoint' => IssuerSettings::endpoint('oauth/authorize'),
            'token_endpoint' => IssuerSettings::endpoint('oauth/token'),
            'userinfo_endpoint' => IssuerSettings::endpoint('oauth/userinfo'),
            'jwks_uri' => IssuerSettings::endpoint('oauth/jwks'),
            'end_session_endpoint' => IssuerSettings::endpoint('oauth/logout'),
            'scopes_supported' => IssuerSettings::supportedScopes(),
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'],
            'code_challenge_methods_supported' => ['S256'],
            'claims_supported' => ['sub', 'iss', 'aud', 'exp', 'iat', 'auth_time', 'nonce', 'name', 'email', 'email_verified', 'entity', 'roles', 'office_user_id', 'financiero_user', 'support'],
            'authorization_response_iss_parameter_supported' => true,
        ])->header('Cache-Control', 'public, max-age=300');
    }

    public function jwks(SigningKey $signingKey): JsonResponse
    {
        return response()->json(['keys' => [$signingKey->jwk()]])
            ->header('Cache-Control', 'public, max-age=300');
    }
}
