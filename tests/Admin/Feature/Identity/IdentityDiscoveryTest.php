<?php

namespace Tests\Admin\Feature\Identity;

use App\Services\Identity\SigningKey;

class IdentityDiscoveryTest extends IdentityIssuerTestCase
{
    public function test_discovery_describes_the_issuer_and_its_endpoints(): void
    {
        $this->get($this->issuer('.well-known/openid-configuration'))
            ->assertOk()
            ->assertJson([
                'issuer' => 'http://accounts.test',
                'authorization_endpoint' => 'http://accounts.test/oauth/authorize',
                'token_endpoint' => 'http://accounts.test/oauth/token',
                'userinfo_endpoint' => 'http://accounts.test/oauth/userinfo',
                'jwks_uri' => 'http://accounts.test/oauth/jwks',
                'end_session_endpoint' => 'http://accounts.test/oauth/logout',
                'response_types_supported' => ['code'],
                'grant_types_supported' => ['authorization_code'],
                'id_token_signing_alg_values_supported' => ['RS256'],
                'code_challenge_methods_supported' => ['S256'],
                'scopes_supported' => ['openid', 'profile', 'email', 'entity'],
            ]);
    }

    public function test_discovery_names_the_claims_financiero_looks_for_before_switching(): void
    {
        $claims = $this->get($this->issuer('.well-known/openid-configuration'))->json('claims_supported');

        $this->assertContains('financiero_user', $claims);
        $this->assertContains('support', $claims);
    }

    public function test_jwks_publishes_the_signing_key(): void
    {
        $this->get($this->issuer('oauth/jwks'))
            ->assertOk()
            ->assertExactJson(['keys' => [(new SigningKey)->jwk()]]);
    }

    public function test_the_issuer_is_only_served_on_its_host(): void
    {
        $this->get('http://localhost/.well-known/openid-configuration')->assertNotFound();
    }

    public function test_every_issuer_route_is_bound_to_the_issuer_host(): void
    {
        $domains = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'identity.'))
            ->map(fn ($route) => $route->getDomain())
            ->unique()->values()->all();

        $this->assertSame(['accounts.test'], $domains);
    }
}
