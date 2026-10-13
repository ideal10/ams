<?php

namespace App\Private\Http\Middleware;

use App\Private\Authorization\RoutePermissionMap;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deny-by-default authorization for Private staff routes: a named route must
 * be listed in `RoutePermissionMap` and the user must hold its permission.
 * `RoutePermissionMap::OPEN_ROUTES` are open to any authenticated staff member.
 */
class AuthorizeRoutePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();

        if ($routeName === null || in_array($routeName, RoutePermissionMap::OPEN_ROUTES, true)) {
            return $next($request);
        }

        $permission = RoutePermissionMap::for($routeName);

        abort_unless(
            $permission !== null && $request->user('private')?->can($permission->value),
            403,
        );

        return $next($request);
    }
}
