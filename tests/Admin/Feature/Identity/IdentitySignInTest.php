<?php

namespace Tests\Admin\Feature\Identity;

class IdentitySignInTest extends IdentityIssuerTestCase
{
    public function test_the_sign_in_page_is_served(): void
    {
        $this->get($this->issuer('login'))->assertOk()->assertViewIs('identity.login');
    }

    public function test_an_account_signs_in_and_returns_to_the_authorization_request(): void
    {
        $this->authorize()->assertRedirect(route('identity.login'));

        $response = $this->post($this->issuer('login'), ['email' => 'ANA@acme.test', 'password' => 'password']);

        $location = (string) $response->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith($this->issuer('oauth/authorize').'?', $location);
        $this->assertEqualsCanonicalizing($this->authorizeParameters(), $query);
        $this->assertAuthenticatedAs($this->account, 'identity');
        $this->assertNotNull($this->account->fresh()->last_login_at);
    }

    public function test_the_sign_in_page_names_the_application_it_continues_to(): void
    {
        $this->authorize()->assertRedirect(route('identity.login'));

        $this->get($this->issuer('login'))
            ->assertOk()
            ->assertSee('Continúa a')
            ->assertSee('Financiero · Alcaldía de Acme');
    }

    public function test_a_wrong_password_is_rejected(): void
    {
        $this->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');

        $this->assertGuest('identity');
    }

    public function test_an_inactive_account_cannot_sign_in(): void
    {
        $this->account->update(['is_active' => false]);

        $this->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest('identity');
    }

    public function test_sign_in_is_throttled_after_five_failures(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'wrong']);
        }

        $this->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest('identity');
    }

    public function test_the_home_page_shows_the_signed_in_account(): void
    {
        $this->get($this->issuer('/'))->assertRedirect(route('identity.login'));

        $this->actingAs($this->account, 'identity')
            ->get($this->issuer('/'))
            ->assertOk()
            ->assertSee('ana@acme.test');
    }

    public function test_signing_out_ends_the_issuer_session(): void
    {
        $this->actingAs($this->account, 'identity')
            ->post($this->issuer('logout'))
            ->assertRedirect(route('identity.login'));

        $this->assertGuest('identity');
    }
}
