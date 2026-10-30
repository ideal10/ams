<?php

namespace Tests\Private\Feature\Authorization;

use App\Private\Authorization\RoutePermissionMap;
use App\Private\Http\Middleware\AuthorizeRoutePermission;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

class RoutePermissionCoverageTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function guardedRouteNames(): array
    {
        return collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => in_array(AuthorizeRoutePermission::class, $route->gatherMiddleware(), true))
            ->map(fn (Route $route): ?string => $route->getName())
            ->filter()
            ->values()
            ->all();
    }

    public function test_every_staff_route_is_mapped_to_a_permission(): void
    {
        $unmapped = array_values(array_filter(
            $this->guardedRouteNames(),
            fn (string $name): bool => RoutePermissionMap::for($name) === null
                && ! in_array($name, RoutePermissionMap::OPEN_ROUTES, true)
                && ! in_array($name, RoutePermissionMap::MODULE_INDEX_ROUTES, true),
        ));

        $this->assertSame([], $unmapped, 'Routes missing from RoutePermissionMap');
    }

    public function test_all_guarded_routes_are_named(): void
    {
        $unnamed = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => in_array(AuthorizeRoutePermission::class, $route->gatherMiddleware(), true))
            ->filter(fn (Route $route): bool => $route->getName() === null)
            ->map(fn (Route $route): string => $route->uri())
            ->values()
            ->all();

        $this->assertSame([], $unnamed);
    }
}
