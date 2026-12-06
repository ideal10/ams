<?php

namespace App\Http\Middleware;

use App\Enums\Portal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 on a tenant portal the current entity has not enabled, or
 * when the tenant has no entity at all. Runs after tenancy is initialized.
 */
class EnsurePortalIsEnabled
{
    public function handle(Request $request, Closure $next, string $portal): Response
    {
        abort_unless(tenant()?->entityRecord?->isPortalEnabled(Portal::from($portal)) ?? false, Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
