<?php

namespace App\Public\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    protected function authenticate($request, array $guards)
    {
        return parent::authenticate($request, array_merge($guards, ['public']));
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('public.login');
    }
}
