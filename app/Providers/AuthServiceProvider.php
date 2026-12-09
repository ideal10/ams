<?php

namespace App\Providers;

use App\Admin\Models\AdminUser;
use App\Auth\FinancieroServiceGuard;
use App\Private\Authorization\AuthorizationChangeLogger;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\PrivateUser;
use Illuminate\Auth\RequestGuard;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Support\CauserResolver;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;

class AuthServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('viewPulse', fn () => Auth::guard('admin')->check() // && Auth::guard('admin')->user()->can('view pulse')
        );

        // Dev-admin data repairs (property data health). Every admin may use them today; a
        // role check can be added here without touching the controllers.
        Gate::define('repair-tenant-data', fn ($user) => $user instanceof AdminUser);

        Event::listen(RoleAttachedEvent::class, [AuthorizationChangeLogger::class, 'roleAttached']);
        Event::listen(RoleDetachedEvent::class, [AuthorizationChangeLogger::class, 'roleDetached']);
        Event::listen(PermissionAttachedEvent::class, [AuthorizationChangeLogger::class, 'permissionAttached']);
        Event::listen(PermissionDetachedEvent::class, [AuthorizationChangeLogger::class, 'permissionDetached']);

        // Super admins pass every ability check. Returning null (not false)
        // lets every other user fall through to the regular permission check.
        Gate::before(fn ($user) => $user instanceof PrivateUser && $user->hasRole(RoleName::SuperAdmin->value) ? true : null);

        // The app has 4 guards (admin/private/public/financiero_service, default
        // is 'admin'), so activitylog's causer must be resolved explicitly
        // instead of through `activitylog.default_auth_driver`: Private staff
        // inside a tenant, Admin users on the central side, nobody for
        // webhooks, jobs and commands (logged as system activity).
        $this->app->make(CauserResolver::class)->resolveUsing(
            fn () => tenancy()->initialized
                ? Auth::guard('private')->user()
                : Auth::guard('admin')->user()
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
