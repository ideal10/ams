<?php

namespace App\Providers;

use App\Auth\FinancieroServiceGuard;
use App\Models\AdminUser;
use App\Office\Authorization\AuthorizationChangeLogger;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\OfficeUser;
use Illuminate\Auth\RequestGuard;
use Illuminate\Database\Eloquent\Model;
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

        Event::listen(RoleAttachedEvent::class, [AuthorizationChangeLogger::class, 'roleAttached']);
        Event::listen(RoleDetachedEvent::class, [AuthorizationChangeLogger::class, 'roleDetached']);
        Event::listen(PermissionAttachedEvent::class, [AuthorizationChangeLogger::class, 'permissionAttached']);
        Event::listen(PermissionDetachedEvent::class, [AuthorizationChangeLogger::class, 'permissionDetached']);

        // Super admins (Office staff and Admin users, each on their own guard)
        // pass every ability check. Returning null (not false) lets every
        // other user fall through to the regular permission check.
        Gate::before(fn ($user) => match (true) {
            $user instanceof OfficeUser => $user->hasRole(RoleName::SuperAdmin->value) ? true : null,
            $user instanceof AdminUser => $user->isSuperAdmin() ? true : null,
            default => null,
        });

        // The app has 4 guards (admin/office/counter/financiero_service, default
        // is 'admin'), so activitylog's causer must be resolved explicitly
        // instead of through `activitylog.default_auth_driver`: Private staff
        // inside a tenant, Admin users on the central side, nobody for
        // webhooks, jobs and commands (logged as system activity). A causer
        // passed explicitly with `causedBy($model)` is kept.
        $this->app->make(CauserResolver::class)->resolveUsing(
            fn (Model|int|string|null $subject = null) => match (true) {
                $subject instanceof Model => $subject,
                tenancy()->initialized => Auth::guard('office')->user(),
                default => Auth::guard('admin')->user(),
            }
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
