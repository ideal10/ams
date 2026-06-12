<?php

namespace App\Public\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    public const GUARD = 'public';

    protected function authenticate($request, array $guards)
    {
        parent::authenticate($request, [static::GUARD, ...$guards]);
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('public.login');
    }
}
