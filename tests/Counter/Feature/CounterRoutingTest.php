<?php

namespace Tests\Counter\Feature;

use App\Http\Middleware\InitializeTenancyByAllowedSubdomain;
use App\Counter\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Counter\Http\Controllers\Auth\RegisteredUserController;
use App\Counter\Http\Controllers\Page\HomeController;
use App\Counter\Http\Controllers\Page\PropertyTaxController;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

class CounterRoutingTest extends TestCase
{
    public function test_counter_routes_are_registered_for_current_public_surface(): void
    {
        $this->assertRouteUses('counter.home', HomeController::class.'@index');
        $this->assertRouteUses('counter.login', AuthenticatedSessionController::class.'@create');
        $this->assertRouteUses('counter.login.store', AuthenticatedSessionController::class.'@store');
        $this->assertRouteUses('counter.logout', AuthenticatedSessionController::class.'@destroy');
        $this->assertRouteUses('counter.register', RegisteredUserController::class.'@create');
        $this->assertRouteUses('counter.register.store', RegisteredUserController::class.'@store');
        $this->assertRouteUses('counter.property-tax.index', PropertyTaxController::class.'@index');
        $this->assertRouteUses('counter.property-tax.search', PropertyTaxController::class.'@search');
        $this->assertRouteUses('counter.property-tax.show', PropertyTaxController::class.'@show');
        $this->assertRouteUses('counter.property-tax.invoice.download', PropertyTaxController::class.'@downloadInvoice');
        $this->assertRouteUses('counter.property-tax.account-statement.download', PropertyTaxController::class.'@downloadAccountStatement');
    }

    public function test_counter_routes_are_tenant_aware(): void
    {
        $homeMiddleware = $this->routeByName('counter.home')->gatherMiddleware();
        $propertyTaxMiddleware = $this->routeByName('counter.property-tax.index')->gatherMiddleware();
        $publicWebGroup = app('router')->getMiddlewareGroups()['counter.web'];
        $tenancyGroup = app('router')->getMiddlewareGroups()['tenancy'];

        $this->assertContains('counter.web', $homeMiddleware);
        $this->assertContains('counter.web', $propertyTaxMiddleware);
        $this->assertContains('tenancy', $publicWebGroup);
        $this->assertContains(PreventAccessFromCentralDomains::class, $tenancyGroup);
        $this->assertContains(InitializeTenancyByAllowedSubdomain::class, $tenancyGroup);
    }
}
