<?php

namespace App\Providers;

use App\Auth\FinancieroServiceGuard;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\PrivateUser;
use Illuminate\Auth\RequestGuard;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Support\CauserResolver;

class AuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('viewPulse', fn () => Auth::guard('admin')->check() // && Auth::guard('admin')->user()->can('view pulse')
        );

        // Super admins pass every ability check. Returning null (not false)
        // lets every other user fall through to the regular permission check.
        Gate::before(fn ($user) => $user instanceof PrivateUser && $user->hasRole(RoleName::SuperAdmin->value) ? true : null);

        // PropertyTax document models (Agreement, AuthorizedInvoice,
        // ClearanceCertificate, Forgiveness) are exclusively Private/Treasury
        // staff-managed. The app has 4 guards (admin/private/public/
        // financiero_service, default is 'admin') so activitylog's causer
        // must resolve against the 'private' guard specifically, not the
        // app-wide default — a global `activitylog.default_auth_driver`
        // config value would misattribute causers if this app ever adopts
        // activitylog for another subapp later.
        $this->app->make(CauserResolver::class)->resolveUsing(fn () => Auth::guard('private')->user());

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
