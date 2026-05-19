<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Auth\AuthenticationException;
use Symfony\Component\HttpFoundation\Response;

class CentralAuth
{
    /**
     * Check if the request is authorized.
     */
    public static function check(Request $request): bool
    {
        return $request->input('app_key') === env('APP_KEY');
    }

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! static::check($request)) {
            throw new AuthenticationException(redirectTo: null);
        }

        return $next($request);
    }
}
