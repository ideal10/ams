<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Services\Identity\Jwt;
use App\Services\Identity\TokenIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The token endpoint: the authorization code grant only, with the client
 * authenticated by its secret (HTTP Basic or form fields) and the PKCE
 * verifier checked against the code's S256 challenge.
 */
class TokenController extends Controller
{
    public function __invoke(Request $request, TokenIssuer $tokens): JsonResponse
    {
        [$clientId, $clientSecret, $usedBasic] = $this->clientCredentials($request);

        $client = $clientId === '' ? null : OAuthClient::query()->with('entity')->find($clientId);

        if ($client === null || ! $client->isUsable() || ! $client->secretMatches($clientSecret)) {
            $response = $this->error('invalid_client', 'Client authentication failed.', 401);

            return $usedBasic ? $response->header('WWW-Authenticate', 'Basic realm="identity"') : $response;
        }

        if ($request->input('grant_type') !== 'authorization_code') {
            return $this->error('unsupported_grant_type', 'Only authorization_code is supported.');
        }

        $code = OAuthAuthorizationCode::query()
            ->with(['account', 'entity'])
            ->find(OAuthAuthorizationCode::hashCode((string) $request->input('code')));

        if ($code === null || $code->oauth_client_id !== $client->getKey()) {
            return $this->error('invalid_grant', 'The authorization code is not valid.');
        }

        if ($code->consumed_at !== null) {
            $tokens->revokeIssuedWith($code);

            return $this->error('invalid_grant', 'The authorization code was already used.');
        }

        if ($code->expires_at->isPast()) {
            return $this->error('invalid_grant', 'The authorization code expired.');
        }

        if ($code->redirect_uri !== (string) $request->input('redirect_uri')) {
            return $this->error('invalid_grant', 'redirect_uri does not match the authorization request.');
        }

        $verifier = (string) $request->input('code_verifier');

        if (! preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier)
            || ! hash_equals($code->code_challenge, Jwt::base64UrlEncode(hash('sha256', $verifier, true)))) {
            return $this->error('invalid_grant', 'The PKCE code_verifier does not match.');
        }

        if ($code->account === null || $code->entity === null || $code->account->membershipFor($code->entity) === null) {
            return $this->error('invalid_grant', 'The account may no longer sign in for this entity.');
        }

        // Claim the code in one conditional update so two concurrent
        // requests cannot both redeem it.
        $claimed = OAuthAuthorizationCode::query()
            ->whereKey($code->getKey())
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        if ($claimed !== 1) {
            $tokens->revokeIssuedWith($code);

            return $this->error('invalid_grant', 'The authorization code was already used.');
        }

        return $this->noStore(response()->json($tokens->issue($code)));
    }

    /**
     * @return array{0: string, 1: string, 2: bool} client id, secret, and whether HTTP Basic was used
     */
    private function clientCredentials(Request $request): array
    {
        $authorization = (string) $request->header('Authorization');

        if (str_starts_with($authorization, 'Basic ')) {
            $decoded = base64_decode(substr($authorization, 6), true);

            if ($decoded !== false && str_contains($decoded, ':')) {
                [$id, $secret] = explode(':', $decoded, 2);

                return [rawurldecode($id), rawurldecode($secret), true];
            }

            return ['', '', true];
        }

        return [(string) $request->input('client_id'), (string) $request->input('client_secret'), false];
    }

    private function error(string $error, string $description, int $status = 400): JsonResponse
    {
        return $this->noStore(response()->json(['error' => $error, 'error_description' => $description], $status));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        return $response->header('Cache-Control', 'no-store')->header('Pragma', 'no-cache');
    }
}
