<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An Admin user signed in with a temporary password (must_change_password)
 * can only choose a new one or sign out: every other change in the panel is
 * refused, even if the browser's modal (ChangeTemporaryPasswordModal) is
 * worked around. Reading pages is still allowed, since they render behind
 * that modal. Applied to the signed-in Admin routes only.
 */
class RequirePasswordChange
{
    private const ALLOWED_ROUTES = ['admin.password.replace-temporary', 'admin.logout'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user('admin')?->must_change_password
            || $request->isMethodSafe()
            || $request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('Primero cambia tu clave temporal.'));
        }

        return back()->with('admin.status', __('Primero cambia tu clave temporal.'));
    }
}
