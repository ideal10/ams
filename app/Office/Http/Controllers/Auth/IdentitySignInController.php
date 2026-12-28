<?php

namespace App\Office\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\IdentityAccount;
use App\Models\OAuthClient;
use App\Office\Models\OfficeUser;
use App\Services\Identity\AuthorizationCodeGrant;
use App\Services\Identity\IssuerSettings;
use App\Services\Identity\Jwt;
use App\Services\Identity\OfficeIdentityClient;
use App\Services\Identity\SigningKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

/**
 * Office as a relying party of the IDEAL.10 issuer (plan phase 2), on while
 * the entity has an Office client (OfficeIdentityClient).
 *
 * The authorization request is a normal browser redirect (code flow, PKCE
 * S256, state and nonce). The issuer runs in this same application, so the
 * callback redeems its code in process (AuthorizationCodeGrant, the token
 * endpoint's own checks) and verifies the ID token with the issuer's signing
 * key, instead of calling its own token URL over HTTP: no client secret has
 * to be stored for Office, and nothing depends on the server reaching its
 * own public hostname. The account's membership for this entity names the
 * Office user to sign in.
 */
class IdentitySignInController extends Controller
{
    public const SESSION_KEY = 'office.identity_sign_in';

    /** `login?sso=failed` shows what failed; plain `login` signs in at once. */
    public const FAILED_PARAMETER = 'sso';

    public const FAILED_VALUE = 'failed';

    /**
     * `?prompt=login` asks for the account again even with an issuer session,
     * for someone whose current account may not enter.
     */
    public function redirect(Request $request): RedirectResponse
    {
        $client = OfficeIdentityClient::current();
        abort_if($client === null, 404);

        $state = Str::random(40);
        $nonce = Str::random(40);
        $verifier = Str::random(64);

        $request->session()->put(self::SESSION_KEY, [
            'state' => $state,
            'nonce' => $nonce,
            'verifier' => $verifier,
        ]);

        return redirect()->away(IssuerSettings::endpoint('oauth/authorize').'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $client->getKey(),
            'redirect_uri' => route('office.sso.callback'),
            'scope' => 'openid profile email entity',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => Jwt::base64UrlEncode(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            ...($request->query('prompt') === 'login' ? ['prompt' => 'login'] : []),
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function callback(Request $request, AuthorizationCodeGrant $grant, SigningKey $signingKey): RedirectResponse
    {
        $client = OfficeIdentityClient::current();
        abort_if($client === null, 404);

        $pending = $request->session()->pull(self::SESSION_KEY);

        if (! is_array($pending) || ! is_string($request->query('state'))
            || ! hash_equals((string) ($pending['state'] ?? ''), $request->query('state'))) {
            return self::failed(__('La solicitud de ingreso venció. Vuelva a intentarlo.'));
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return self::failed($request->query('error') === 'access_denied'
                ? __('Su cuenta IDEAL.10 no tiene acceso a esta entidad.')
                : __('IDEAL.10 no pudo completar el ingreso. Vuelva a intentarlo.'));
        }

        try {
            $tokens = $grant->redeem($client, (string) $request->query('code'), route('office.sso.callback'), (string) $pending['verifier']);
            $claims = $signingKey->verify($tokens['id_token']);
        } catch (RuntimeException|JsonException) {
            return self::failed(__('IDEAL.10 no pudo completar el ingreso. Vuelva a intentarlo.'));
        }

        if (! $this->claimsAreValid($claims, $client, (string) $pending['nonce'])) {
            return self::failed(__('IDEAL.10 no pudo completar el ingreso. Vuelva a intentarlo.'));
        }

        $user = $this->officeUserFor((string) $claims['sub'], $client);

        if ($user === null) {
            return self::failed(__('Su cuenta IDEAL.10 no está vinculada a un usuario de la oficina de esta entidad.'));
        }

        Auth::guard('office')->login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('office.root'));
    }

    /**
     * @param  array<string, mixed>|null  $claims
     */
    private function claimsAreValid(?array $claims, OAuthClient $client, string $nonce): bool
    {
        return $claims !== null
            && ($claims['iss'] ?? null) === IssuerSettings::url()
            && ($claims['aud'] ?? null) === $client->getKey()
            && is_int($claims['exp'] ?? null) && $claims['exp'] > now()->getTimestamp()
            && is_string($claims['nonce'] ?? null) && hash_equals($nonce, $claims['nonce'])
            && is_string($claims['sub'] ?? null);
    }

    /**
     * The Office user the account's membership for this entity names.
     */
    private function officeUserFor(string $subject, OAuthClient $client): ?OfficeUser
    {
        $membership = IdentityAccount::query()->find($subject)?->membershipFor($client->entity);

        return $membership?->office_user_id === null ? null : OfficeUser::query()->find($membership->office_user_id);
    }

    /**
     * Back to the login page, which shows the message instead of signing in.
     */
    public static function failed(string $message): RedirectResponse
    {
        return to_route('office.login', [self::FAILED_PARAMETER => self::FAILED_VALUE])->with('office.error', $message);
    }
}
