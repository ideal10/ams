<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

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
