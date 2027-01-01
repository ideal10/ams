<?php

namespace Tests\Office\Feature;

use App\Http\Middleware\InitializeTenancyByAllowedSubdomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Stancl\Tenancy\Exceptions\NotASubdomainException;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedOnDomainException;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class MultipleCentralDomainsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenancy.central_domains' => ['ideal-10.com', 'webams.co'],
            'tenancy.subdomain_tenancy_domains' => ['webams.co'],
        ]);
    }

    public function test_subdomain_of_central_only_domain_is_not_a_tenant(): void
    {
        $this->expectException(NotASubdomainException::class);

        $this->runSubdomainMiddleware('acme.ideal-10.com');
    }

    public function test_subdomain_of_subdomain_tenancy_domain_attempts_tenant_lookup(): void
    {
        $this->expectException(TenantCouldNotBeIdentifiedOnDomainException::class);

        $this->runSubdomainMiddleware('acme.webams.co');
    }

    public function test_central_domains_themselves_are_not_subdomains(): void
    {
        foreach (['ideal-10.com', 'webams.co', 'a.b.webams.co', 'evilwebams.co', 'acme.webams.co.evil.com'] as $host) {
            try {
                $this->runSubdomainMiddleware($host);
                $this->fail("{$host} should not resolve a tenant subdomain.");
            } catch (NotASubdomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_every_central_domain_is_blocked_for_tenant_routes(): void
    {
        foreach (['ideal-10.com', 'webams.co'] as $host) {
            try {
                (new PreventAccessFromCentralDomains)->handle(
                    Request::create("http://{$host}/"),
                    fn () => response('ok'),
                );
                $this->fail("{$host} should have been aborted.");
            } catch (NotFoundHttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
    }

    public function test_null_subdomain_tenancy_setting_allows_every_central_domain(): void
    {
        config(['tenancy.subdomain_tenancy_domains' => null]);

        $this->expectException(TenantCouldNotBeIdentifiedOnDomainException::class);

        $this->runSubdomainMiddleware('acme.ideal-10.com');
    }

    public function test_an_address_of_no_entity_answers_404_and_is_not_reported(): void
    {
        config(['app.debug' => false, 'tenancy.subdomain_tenancy_domains' => null]);
        Exceptions::fake();

        foreach (['acme.webams.co', 'a.b.webams.co'] as $host) {
            foreach (['/', '/office/login'] as $path) {
                $this->get("http://{$host}{$path}")->assertNotFound();
            }
            $this->getJson("http://{$host}/office/login")->assertNotFound()->assertJsonMissingPath('exception');
        }

        Exceptions::assertNothingReported();
    }

    private function runSubdomainMiddleware(string $host): void
    {
        app(InitializeTenancyByAllowedSubdomain::class)->handle(Request::create("http://{$host}/"), fn () => response('ok'));
    }
}
