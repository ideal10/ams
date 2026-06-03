<?php

namespace Tests\Private\Feature;

use App\Private\Http\Middleware\Authenticate;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

class PrivateRoutingTest extends TestCase
{
    public function test_private_routes_are_registered_under_private_prefix(): void
    {
        $this->assertSame('private/login', $this->routeByName('private.login')->uri());
        $this->assertSame('private/logout', $this->routeByName('private.logout')->uri());
        $this->assertSame('private/treasury', $this->routeByName('private.treasury.index')->uri());
        $this->assertSame('private/treasury/property_tax', $this->routeByName('private.treasury.property_tax.index')->uri());
        $this->assertSame('private/api/v1/ziggy', $this->routeByName('private.api.v1.ziggy')->uri());
    }

    public function test_private_web_routes_are_tenant_aware(): void
    {
        $treasuryMiddleware = $this->routeByName('private.treasury.index')->gatherMiddleware();
        $loginMiddleware = $this->routeByName('private.login')->gatherMiddleware();
        $privateWebGroup = app('router')->getMiddlewareGroups()['private.web'];
        $tenancyGroup = app('router')->getMiddlewareGroups()['tenancy'];

        $this->assertContains('private.web', $treasuryMiddleware);
        $this->assertContains('private.web', $loginMiddleware);
        $this->assertContains('tenancy', $privateWebGroup);
        $this->assertContains(PreventAccessFromCentralDomains::class, $tenancyGroup);
        $this->assertContains(InitializeTenancyBySubdomain::class, $tenancyGroup);
    }

    public function test_private_auth_middleware_redirects_to_private_login(): void
    {
        $middleware = new class(app('auth')) extends Authenticate
        {
            public function redirectFor(Request $request): ?string
            {
                return $this->redirectTo($request);
            }
        };

        $this->assertSame(route('private.login'), $middleware->redirectFor(Request::create('/private/treasury')));
    }
}
