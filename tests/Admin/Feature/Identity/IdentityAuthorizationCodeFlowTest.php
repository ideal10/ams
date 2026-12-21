<?php

namespace Tests\Admin\Feature\Identity;

use App\Models\Entity;
use App\Models\IdentityMembership;
use App\Models\OAuthAccessToken;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Services\Identity\Jwt;
use App\Services\Identity\SigningKey;
use Database\Factories\OAuthClientFactory;

class IdentityAuthorizationCodeFlowTest extends IdentityIssuerTestCase
{
    public function test_the_full_flow_issues_a_signed_id_token_with_the_entity_claim(): void
    {
        $this->actingAs($this->account, 'identity');

        $query = $this->redirectQuery($this->authorize()->assertRedirect());

        $this->assertSame('state-123', $query['state']);
        $this->assertSame('http://accounts.test', $query['iss']);

        $tokens = $this->exchange($query['code'])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'scope', 'id_token'])
            ->json();

        $this->assertSame('Bearer', $tokens['token_type']);
        $this->assertSame('openid profile email entity', $tokens['scope']);

        $claims = (new SigningKey)->verify($tokens['id_token']);

        $this->assertNotNull($claims);
        $this->assertSame('http://accounts.test', $claims['iss']);
        $this->assertSame($this->client->getKey(), $claims['aud']);
        $this->assertSame($this->account->getKey(), $claims['sub']);
        $this->assertSame('nonce-456', $claims['nonce']);
        $this->assertSame('Ana Pérez', $claims['name']);
        $this->assertSame('ana@acme.test', $claims['email']);
        $this->assertTrue($claims['email_verified']);
        $this->assertSame([
            'id' => $this->entity->getKey(),
            'slug' => 'acme',
            'subdomain' => 'acme',
            'name' => 'Alcaldía de Acme',
        ], $claims['entity']);
        $this->assertSame(['Tesorero'], $claims['roles']);
        $this->assertSame('01JFAKEOFFICEUSER000000000', $claims['office_user_id']);
        $this->assertGreaterThan(time(), $claims['exp']);
        $this->assertSame(
            Jwt::base64UrlEncode(substr(hash('sha256', $tokens['access_token'], true), 0, 16)),
            $claims['at_hash'],
        );
    }

    public function test_userinfo_returns_the_same_claims_for_the_access_token(): void
    {
        $tokens = $this->exchange($this->codeForSignedInAccount())->json();

        $this->withToken($tokens['access_token'])
            ->get($this->issuer('oauth/userinfo'))
            ->assertOk()
            ->assertJson([
                'sub' => $this->account->getKey(),
                'email' => 'ana@acme.test',
                'entity' => ['slug' => 'acme'],
                'roles' => ['Tesorero'],
            ]);
    }

    public function test_scopes_limit_the_claims(): void
    {
        $this->actingAs($this->account, 'identity');
        $code = $this->redirectQuery($this->authorize(['scope' => 'openid unknown'])->assertRedirect())['code'];

        $tokens = $this->exchange($code)->assertOk()->json();
        $claims = (new SigningKey)->verify($tokens['id_token']);

        $this->assertSame('openid', $tokens['scope']);
        $this->assertArrayNotHasKey('email', $claims);
        $this->assertArrayNotHasKey('entity', $claims);
        $this->assertArrayNotHasKey('roles', $claims);
    }

    public function test_an_unknown_client_gets_an_error_page_and_no_redirect(): void
    {
        $this->authorize(['client_id' => '01JNOTACLIENT0000000000000'])
            ->assertStatus(400)
            ->assertViewIs('identity.error');
    }

    public function test_an_unregistered_redirect_uri_gets_an_error_page_and_no_redirect(): void
    {
        $this->authorize(['redirect_uri' => 'https://evil.test/callback'])
            ->assertStatus(400)
            ->assertViewIs('identity.error');
    }

    public function test_a_revoked_client_gets_an_error_page(): void
    {
        $this->client->update(['revoked_at' => now()]);

        $this->authorize()->assertStatus(400);
    }

    public function test_a_client_of_an_inactive_entity_gets_an_error_page(): void
    {
        $this->entity->update(['is_active' => false]);

        $this->authorize()->assertStatus(400);
    }

    public function test_pkce_is_required(): void
    {
        $this->actingAs($this->account, 'identity');

        $query = $this->redirectQuery($this->authorize(['code_challenge_method' => 'plain'])->assertRedirect());
        $this->assertSame('invalid_request', $query['error']);
        $this->assertSame('state-123', $query['state']);

        $query = $this->redirectQuery($this->authorize(['code_challenge' => ''])->assertRedirect());
        $this->assertSame('invalid_request', $query['error']);
    }

    public function test_only_the_code_response_type_with_openid_is_accepted(): void
    {
        $this->actingAs($this->account, 'identity');

        $this->assertSame('unsupported_response_type', $this->redirectQuery($this->authorize(['response_type' => 'token']))['error']);
        $this->assertSame('invalid_scope', $this->redirectQuery($this->authorize(['scope' => 'profile email']))['error']);
    }

    public function test_a_guest_is_sent_to_sign_in_unless_prompt_is_none(): void
    {
        $this->authorize()->assertRedirect(route('identity.login'));

        $this->assertSame('login_required', $this->redirectQuery($this->authorize(['prompt' => 'none']))['error']);
    }

    public function test_prompt_login_asks_a_signed_in_account_to_sign_in_again(): void
    {
        $this->actingAs($this->account, 'identity');

        $this->authorize(['prompt' => 'login'])->assertRedirect(route('identity.login'));
        $this->assertGuest('identity');

        $this->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'password']);

        $this->assertArrayHasKey('code', $this->redirectQuery($this->authorize(['prompt' => 'login'])));
    }

    public function test_an_account_without_a_membership_for_the_entity_is_denied(): void
    {
        IdentityMembership::query()->update(['entity_id' => Entity::factory()->create()->getKey()]);
        $this->actingAs($this->account, 'identity');

        $this->assertSame('access_denied', $this->redirectQuery($this->authorize())['error']);
        $this->assertSame(0, OAuthAuthorizationCode::query()->count());
    }

    public function test_an_inactive_membership_is_denied(): void
    {
        IdentityMembership::query()->update(['is_active' => false]);
        $this->actingAs($this->account, 'identity');

        $this->assertSame('access_denied', $this->redirectQuery($this->authorize())['error']);
    }

    public function test_the_code_is_stored_hashed(): void
    {
        $code = $this->codeForSignedInAccount();

        $this->assertNull(OAuthAuthorizationCode::query()->find($code));
        $this->assertNotNull(OAuthAuthorizationCode::query()->find(OAuthAuthorizationCode::hashCode($code)));
    }

    public function test_the_client_authenticates_with_http_basic(): void
    {
        $code = $this->codeForSignedInAccount();

        $this->withHeader('Authorization', 'Basic '.base64_encode($this->client->getKey().':'.OAuthClientFactory::SECRET))
            ->post($this->issuer('oauth/token'), [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => self::REDIRECT_URI,
                'code_verifier' => self::VERIFIER,
            ])
            ->assertOk();
    }

    public function test_a_wrong_client_secret_is_rejected(): void
    {
        $this->exchange($this->codeForSignedInAccount(), ['client_secret' => 'nope'])
            ->assertStatus(401)
            ->assertJson(['error' => 'invalid_client']);
    }

    public function test_a_wrong_code_verifier_is_rejected(): void
    {
        $this->exchange($this->codeForSignedInAccount(), ['code_verifier' => str_repeat('a', 43)])
            ->assertStatus(400)
            ->assertJson(['error' => 'invalid_grant']);
    }

    public function test_a_different_redirect_uri_is_rejected(): void
    {
        $this->exchange($this->codeForSignedInAccount(), ['redirect_uri' => 'https://acme.financiero.test/other'])
            ->assertJson(['error' => 'invalid_grant']);
    }

    public function test_an_expired_code_is_rejected(): void
    {
        $code = $this->codeForSignedInAccount();
        $this->travel(61)->seconds();

        $this->exchange($code)->assertJson(['error' => 'invalid_grant']);
    }

    public function test_a_code_is_redeemed_once_and_reuse_revokes_its_token(): void
    {
        $code = $this->codeForSignedInAccount();
        $tokens = $this->exchange($code)->assertOk()->json();

        $this->exchange($code)->assertStatus(400)->assertJson(['error' => 'invalid_grant']);

        $this->assertNotNull(OAuthAccessToken::query()->find(OAuthAccessToken::hashToken($tokens['access_token']))->revoked_at);
        $this->withToken($tokens['access_token'])->get($this->issuer('oauth/userinfo'))->assertUnauthorized();
    }

    public function test_another_clients_code_is_rejected(): void
    {
        $code = $this->codeForSignedInAccount();
        $other = OAuthClient::factory()->create();

        $this->exchange($code, ['client_id' => $other->getKey()])->assertJson(['error' => 'invalid_grant']);
    }

    public function test_only_the_authorization_code_grant_is_supported(): void
    {
        $this->exchange('x', ['grant_type' => 'password'])->assertJson(['error' => 'unsupported_grant_type']);
    }

    public function test_userinfo_rejects_unknown_expired_and_unauthorized_tokens(): void
    {
        $this->get($this->issuer('oauth/userinfo'))->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
        $this->withToken('nope')->get($this->issuer('oauth/userinfo'))->assertUnauthorized();

        $tokens = $this->exchange($this->codeForSignedInAccount())->json();

        IdentityMembership::query()->update(['is_active' => false]);
        $this->withToken($tokens['access_token'])->get($this->issuer('oauth/userinfo'))->assertUnauthorized();

        IdentityMembership::query()->update(['is_active' => true]);
        $this->travel(3601)->seconds();
        $this->withToken($tokens['access_token'])->get($this->issuer('oauth/userinfo'))->assertUnauthorized();
    }
}
