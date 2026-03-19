<?php

namespace App\Http\Middleware;

use Closure;

class ForceCSP
{
    public function handle($request, Closure $next)
    {
        $response = $next($request);

        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; img-src 'self' data:;"
        );

        return $response;
    }
}
