<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Vite as FoundationVite;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * Tests never use a running Vite dev server: with `npm run dev` up, its
     * public/hot file would switch the asset tags and Inertia's SSR to the dev
     * server (Inertia renders SSR through it when it is hot), so results would
     * depend on whether the developer has Vite running. Tenancy rebinds Vite
     * when it is first used, so every instance resolved gets the other path.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $hotFile = storage_path('framework/testing/vite.hot');
        $this->app->resolving(FoundationVite::class, fn (FoundationVite $vite) => $vite->useHotFile($hotFile));
        Vite::useHotFile($hotFile);
    }

    protected function routeByName(string $name): Route
    {
        $route = app('router')->getRoutes()->getByName($name);

        Assert::assertNotNull($route, "Expected route [{$name}] to be registered.");

        return $route;
    }

    protected function assertRouteUses(string $name, string $controller): void
    {
        $route = $this->routeByName($name);

        $this->assertSame($controller, $route->getActionName());
    }
}
