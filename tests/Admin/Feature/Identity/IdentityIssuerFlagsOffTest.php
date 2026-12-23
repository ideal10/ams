<?php

namespace Tests\Admin\Feature\Identity;

use App\Services\Identity\IssuerSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The identity issuer lands dark: with IDENTITY_ISSUER_ENABLED unset (as in
 * production until the SSO rollout) no issuer route exists, AMS answers its
 * URLs as before, and nothing is sent to Financiero or anywhere else.
 */
class IdentityIssuerFlagsOffTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_issuer_is_disabled_by_default(): void
    {
        $this->assertFalse(config('identity.issuer.enabled'));
        $this->assertFalse(IssuerSettings::enabled());
    }

    public function test_no_issuer_route_is_registered(): void
    {
        $names = collect(app('router')->getRoutes()->getRoutes())
            ->map(fn ($route) => (string) $route->getName())
            ->filter(fn (string $name) => str_starts_with($name, 'identity.'));

        $this->assertSame([], $names->values()->all());
    }

    public function test_issuer_urls_are_not_served(): void
    {
        foreach (['/.well-known/openid-configuration', '/oauth/jwks', '/oauth/authorize?client_id=x'] as $path) {
            $this->get('http://localhost'.$path)->assertNotFound();
        }

        $this->post('http://localhost/oauth/token', ['grant_type' => 'authorization_code'])->assertNotFound();
    }

    public function test_enabling_without_an_issuer_url_keeps_it_off(): void
    {
        config(['identity.issuer.enabled' => true, 'identity.issuer.url' => null]);

        $this->assertFalse(IssuerSettings::enabled());
    }

    public function test_nothing_is_sent_to_financiero_or_any_other_host(): void
    {
        // The Site's 404 page is rendered by the local SSR server, over HTTP.
        config(['inertia.ssr.enabled' => false]);
        Http::fake();
        Http::preventStrayRequests();

        $this->get('http://localhost/.well-known/openid-configuration')->assertNotFound();
        $this->get('http://localhost/admin/login')->assertOk();

        Http::assertNothingSent();
    }
}
