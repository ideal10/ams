<?php

namespace Tests\Public\Feature;

use App\Http\Middleware\InitializeTenancyByAllowedSubdomain;
use App\Public\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Public\Http\Controllers\Auth\RegisteredUserController;
use App\Public\Http\Controllers\Page\HomeController;
use App\Public\Http\Controllers\Page\PropertyTaxController;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

class PublicRoutingTest extends TestCase
{
    public function test_public_routes_are_registered_for_current_public_surface(): void
    {
        $this->assertRouteUses('public.home', HomeController::class.'@index');
        $this->assertRouteUses('public.login', AuthenticatedSessionController::class.'@create');
        $this->assertRouteUses('public.login.store', AuthenticatedSessionController::class.'@store');
        $this->assertRouteUses('public.logout', AuthenticatedSessionController::class.'@destroy');
        $this->assertRouteUses('public.register', RegisteredUserController::class.'@create');
        $this->assertRouteUses('public.register.store', RegisteredUserController::class.'@store');
        $this->assertRouteUses('public.property-tax.index', PropertyTaxController::class.'@index');
        $this->assertRouteUses('public.property-tax.search', PropertyTaxController::class.'@search');
        $this->assertRouteUses('public.property-tax.show', PropertyTaxController::class.'@show');
        $this->assertRouteUses('public.property-tax.invoice.download', PropertyTaxController::class.'@downloadInvoice');
        $this->assertRouteUses('public.property-tax.account-statement.download', PropertyTaxController::class.'@downloadAccountStatement');
    }

    public function test_public_routes_are_tenant_aware(): void
    {
        $homeMiddleware = $this->routeByName('public.home')->gatherMiddleware();
        $propertyTaxMiddleware = $this->routeByName('public.property-tax.index')->gatherMiddleware();
        $publicWebGroup = app('router')->getMiddlewareGroups()['public.web'];
        $tenancyGroup = app('router')->getMiddlewareGroups()['tenancy'];

        $this->assertContains('public.web', $homeMiddleware);
        $this->assertContains('public.web', $propertyTaxMiddleware);
        $this->assertContains('tenancy', $publicWebGroup);
        $this->assertContains(PreventAccessFromCentralDomains::class, $tenancyGroup);
        $this->assertContains(InitializeTenancyByAllowedSubdomain::class, $tenancyGroup);
    }
}
