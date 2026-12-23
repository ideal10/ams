<?php

namespace App\Office\Http\Middleware;

use App\Enums\TenantFeature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 for pages of a feature the tenant has not turned on, as if
 * they did not exist yet. With several features, any of them opens the page.
 */
class EnsureTenantFeature
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        abort_unless(array_any($features, fn (string $feature): bool => TenantFeature::from($feature)->active()), 404);

        return $next($request);
    }
}
