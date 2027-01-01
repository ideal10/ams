<?php

namespace Tests\Admin\Feature\Identity;

use Illuminate\Auth\Events\Attempting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;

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

    /**
     * The database takes these as "ana@acme.test"; each way of writing it
     * would otherwise be five more tries.
     */
    public function test_only_the_address_as_it_is_signs_in(): void
    {
        foreach (["an\u{034F}a@acme.test", "a\u{FE0F}na@acme.test", 'ⓐna@acme.test', 'aná@acme.test'] as $email) {
            $this->post($this->issuer('login'), ['email' => $email, 'password' => 'password'])->assertSessionHasErrors('email');
            $this->assertGuest('identity');
        }
    }

    public function test_tries_sent_together_are_counted_before_they_are_checked(): void
    {
        $counted = null;
        Event::listen(Attempting::class, function () use (&$counted): void {
            $counted = RateLimiter::attempts('identity-login:ana@acme.test|127.0.0.1');
        });

        $this->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'wrong']);

        $this->assertSame(1, $counted);
    }

    public function test_one_ipv6_network_is_one_caller(): void
    {
        foreach (range(1, 5) as $host) {
            $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$host}"])->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'wrong']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:aaaa::9'])->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('identity');

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])->post($this->issuer('login'), ['email' => 'ana@acme.test', 'password' => 'password'])->assertSessionHasNoErrors();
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
