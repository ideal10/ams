<?php

namespace App\Public\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    public const GUARD = 'public';

    protected function authenticate($request, array $guards)
    {
        return parent::authenticate($request, array_merge([self::GUARD], $guards));
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('public.login');
    }
}
