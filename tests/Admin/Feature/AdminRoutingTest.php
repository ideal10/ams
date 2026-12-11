<?php

namespace Tests\Admin\Feature;

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EntityDirectoryController;
use App\Site\Http\Controllers\PageController;
use Tests\TestCase;

class AdminRoutingTest extends TestCase
{
    public function test_admin_routes_are_registered_on_central_domain(): void
    {
        $this->assertRouteUses('admin.login', AuthenticatedSessionController::class.'@create');
        $this->assertRouteUses('admin.login.store', AuthenticatedSessionController::class.'@store');
        $this->assertRouteUses('admin.logout', AuthenticatedSessionController::class.'@destroy');
        $this->assertRouteUses('admin.dashboard', DashboardController::class.'@index');
        $this->assertRouteUses('admin.entity-directory.index', EntityDirectoryController::class.'@index');

        $this->assertSame('localhost', $this->routeByName('admin.dashboard')->getDomain());
    }

    public function test_the_central_domain_root_is_the_site_home(): void
    {
        $this->assertRouteUses('site.home', PageController::class.'@home');
        $this->assertSame('localhost', $this->routeByName('site.home')->getDomain());
        $this->assertNull(app('router')->getRoutes()->getByName('admin.welcome'));
    }

    public function test_admin_protected_routes_use_admin_auth_middleware(): void
    {
        $this->assertContains('auth:admin', $this->routeByName('admin.dashboard')->gatherMiddleware());
        $this->assertContains('auth:admin', $this->routeByName('admin.entity-directory.index')->gatherMiddleware());
    }
}
