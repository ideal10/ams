<?php

namespace Tests\Admin\Feature\Identity;

class IdentityEndSessionTest extends IdentityIssuerTestCase
{
    private const POST_LOGOUT_URI = 'https://acme.financiero.test/auth/login';

    public function test_logout_returns_to_a_registered_uri_with_the_state(): void
    {
        $this->actingAs($this->account, 'identity')
            ->get($this->issuer('oauth/logout').'?'.http_build_query([
                'client_id' => $this->client->getKey(),
                'post_logout_redirect_uri' => self::POST_LOGOUT_URI,
                'state' => 'bye',
            ]))
            ->assertRedirect(self::POST_LOGOUT_URI.'?state=bye');

        $this->assertGuest('identity');
    }

    public function test_the_client_can_be_named_by_the_id_token_hint(): void
    {
        $idToken = $this->exchange($this->codeForSignedInAccount())->json('id_token');

        $this->get($this->issuer('oauth/logout').'?'.http_build_query([
            'id_token_hint' => $idToken,
            'post_logout_redirect_uri' => self::POST_LOGOUT_URI,
        ]))->assertRedirect(self::POST_LOGOUT_URI);

        $this->assertGuest('identity');
    }

    public function test_an_unregistered_uri_shows_the_signed_out_page(): void
    {
        $this->actingAs($this->account, 'identity')
            ->get($this->issuer('oauth/logout').'?'.http_build_query([
                'client_id' => $this->client->getKey(),
                'post_logout_redirect_uri' => 'https://evil.test/',
            ]))
            ->assertOk()
            ->assertViewIs('identity.signed-out');

        $this->assertGuest('identity');
    }

    public function test_a_forged_id_token_hint_names_no_client(): void
    {
        $this->get($this->issuer('oauth/logout').'?'.http_build_query([
            'id_token_hint' => 'e30.e30.e30',
            'post_logout_redirect_uri' => self::POST_LOGOUT_URI,
        ]))->assertViewIs('identity.signed-out');
    }
}
