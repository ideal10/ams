<?php

namespace App\Private\Http\Middleware;

use App\Private\Casts\Treasury\MoneyCast;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Financiero does not handle fractions, so every money attribute a model
 * serializes into a response for it is rounded up to a whole unit, the same
 * rounding the rest of the bridge applies.
 */
class SerializeMoneyAsWholeUnits
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return MoneyCast::withWholeUnitSerialization(fn () => $next($request));
    }
}
