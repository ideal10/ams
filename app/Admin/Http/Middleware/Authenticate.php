<?php

namespace App\Admin\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    public const GUARD = 'admin';

    protected function authenticate($request, array $guards)
    {
        parent::authenticate($request, array_merge([self::GUARD], $guards));
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('admin.login');
    }
}
