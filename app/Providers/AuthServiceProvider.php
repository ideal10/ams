<?php

namespace App\Providers;

use App\Auth\FinancieroServiceGuard;
use Illuminate\Auth\RequestGuard;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('viewPulse', fn () => Auth::guard('admin')->check() // && Auth::guard('admin')->user()->can('view pulse')
        );

        Auth::extend('financiero_sanctum', function ($app, $name, array $config) {
            return new RequestGuard(
                new FinancieroServiceGuard(
                    $app['auth'],
                    config('sanctum.expiration'),
                    $config['provider'] ?? null,
                    config('sanctum.last_used_at', true),
                ),
                $app['request'],
                $app['auth']->createUserProvider($config['provider'] ?? null),
            );
        });
    }
}
