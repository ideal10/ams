<?php

namespace App\Office\Http\Middleware;

use App\Enums\TenantFeature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 for pages of a feature the tenant has not turned on, as if
 * they did not exist yet.
 */
class EnsureTenantFeature
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(TenantFeature::from($feature)->active(), 404);

        return $next($request);
    }
}
