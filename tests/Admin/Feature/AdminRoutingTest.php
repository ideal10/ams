<?php

namespace Tests\Admin\Feature;

use App\Admin\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Admin\Http\Controllers\DashboardController;
use App\Admin\Http\Controllers\TenantController;
use App\Admin\Http\Controllers\WelcomeController;
use Tests\TestCase;

class AdminRoutingTest extends TestCase
{
    public function test_admin_routes_are_registered_on_central_domain(): void
    {
        $this->assertRouteUses('admin.welcome', WelcomeController::class.'@index');
        $this->assertRouteUses('admin.login', AuthenticatedSessionController::class.'@create');
        $this->assertRouteUses('admin.login.store', AuthenticatedSessionController::class.'@store');
        $this->assertRouteUses('admin.logout', AuthenticatedSessionController::class.'@destroy');
        $this->assertRouteUses('admin.dashboard', DashboardController::class.'@index');
        $this->assertRouteUses('admin.tenants.index', TenantController::class.'@index');

        $this->assertSame('localhost', $this->routeByName('admin.welcome')->getDomain());
        $this->assertSame('localhost', $this->routeByName('admin.dashboard')->getDomain());
    }

    public function test_admin_protected_routes_use_admin_auth_middleware(): void
    {
        $this->assertContains('admin.auth', $this->routeByName('admin.dashboard')->gatherMiddleware());
        $this->assertContains('admin.auth', $this->routeByName('admin.tenants.index')->gatherMiddleware());
    }
}
