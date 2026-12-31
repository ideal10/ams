<?php

namespace App\Office\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes the id Financiero gave its message on every log line of the request,
 * so that both sides' logs can be read together.
 */
class ShareBridgeCorrelationId
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $request->header('X-Correlation-Id');

        if (Str::isUlid($correlationId)) {
            Context::add('correlation_id', $correlationId);
        }

        return $next($request);
    }
}
