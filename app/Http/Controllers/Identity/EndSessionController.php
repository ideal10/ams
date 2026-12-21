<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\OAuthClient;
use App\Services\Identity\SigningKey;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * RP-initiated logout: ends the issuer session and, when the client names a
 * registered post-logout URI (identified by `client_id` or by the `aud` of
 * `id_token_hint`), returns there with `state`. Back-channel logout is a
 * later phase.
 */
class EndSessionController extends Controller
{
    public function __invoke(Request $request, SigningKey $signingKey): Response
    {
        $clientId = (string) $request->input('client_id');

        if ($clientId === '' && $request->filled('id_token_hint')) {
            try {
                $aud = $signingKey->verify((string) $request->input('id_token_hint'))['aud'] ?? null;
            } catch (Throwable) {
                $aud = null;
            }

            $clientId = is_string($aud) ? $aud : '';
        }

        SessionController::signOut($request);

        $postLogoutUri = (string) $request->input('post_logout_redirect_uri');
        $client = $clientId === '' ? null : OAuthClient::query()->find($clientId);

        if ($postLogoutUri !== '' && $client !== null && $client->revoked_at === null && $client->allowsPostLogoutRedirectUri($postLogoutUri)) {
            $state = $request->input('state');
            $query = $state === null ? '' : (str_contains($postLogoutUri, '?') ? '&' : '?').http_build_query(['state' => $state], '', '&', PHP_QUERY_RFC3986);

            return redirect()->away($postLogoutUri.$query);
        }

        return response()->view('identity.signed-out');
    }
}
