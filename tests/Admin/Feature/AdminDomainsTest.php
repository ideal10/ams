<?php

namespace Tests\Admin\Feature;

use Tests\TestCase;

class AdminDomainsTest extends TestCase
{
    protected function setUp(): void
    {
        $_ENV['APP_DOMAIN'] = $_SERVER['APP_DOMAIN'] = 'ideal-10.com,webams.co';
        $_ENV['APP_ADMIN_DOMAINS'] = $_SERVER['APP_ADMIN_DOMAINS'] = 'ideal-10.com';

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        unset($_ENV['APP_DOMAIN'], $_SERVER['APP_DOMAIN'], $_ENV['APP_ADMIN_DOMAINS'], $_SERVER['APP_ADMIN_DOMAINS']);
    }

    public function test_admin_routes_are_registered_only_on_admin_domains(): void
    {
        $domains = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.'))
            ->map(fn ($route) => $route->getDomain())
            ->unique()
            ->values()
            ->all();

        $this->assertSame(['ideal-10.com'], $domains);
    }

    public function test_site_routes_are_registered_only_on_admin_domains(): void
    {
        $domains = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'site.'))
            ->map(fn ($route) => $route->getDomain())
            ->unique()
            ->values()
            ->all();

        $this->assertSame(['ideal-10.com'], $domains);
    }

    public function test_the_site_is_not_reachable_on_the_tenant_only_domain(): void
    {
        $this->get('http://webams.co/nosotros')
            ->assertNotFound()
            ->assertDontSee('Página no encontrada.');
    }

    public function test_admin_is_not_reachable_on_the_tenant_only_domain(): void
    {
        $this->get('http://webams.co/admin/login')->assertNotFound();
    }

    public function test_tenant_only_domain_apex_redirects_to_the_first_admin_domain(): void
    {
        $this->get('http://webams.co/')->assertRedirect('http://ideal-10.com')->assertStatus(301);
    }
}
