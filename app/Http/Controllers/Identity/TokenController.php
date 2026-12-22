<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\OAuthClient;
use App\Services\Identity\AuthorizationCodeGrant;
use App\Services\Identity\InvalidGrant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The token endpoint: the authorization code grant only, with the client
 * authenticated by its secret (HTTP Basic or form fields) and the PKCE
 * verifier checked against the code's S256 challenge (AuthorizationCodeGrant).
 */
class TokenController extends Controller
{
    public function __invoke(Request $request, AuthorizationCodeGrant $grant): JsonResponse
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

        try {
            $tokens = $grant->redeem(
                $client,
                (string) $request->input('code'),
                (string) $request->input('redirect_uri'),
                (string) $request->input('code_verifier'),
            );
        } catch (InvalidGrant $invalid) {
            return $this->error('invalid_grant', $invalid->getMessage());
        }

        return $this->noStore(response()->json($tokens));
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
