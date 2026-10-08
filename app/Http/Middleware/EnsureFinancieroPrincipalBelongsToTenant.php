<?php

namespace App\Http\Middleware;

use App\Models\FinancieroServicePrincipal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A financiero service token is minted for one tenant, but its lookup runs on
 * the central connection, so the guard alone accepts it on any tenant's host.
 * This rejects a principal that belongs to a different tenant than the one the
 * request was initialized for.
 */
class EnsureFinancieroPrincipalBelongsToTenant
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $principal = $request->user();

        abort_unless(
            $principal instanceof FinancieroServicePrincipal && $principal->tenant_id === tenant()?->getTenantKey(),
            403,
        );

        return $next($request);
    }
}
