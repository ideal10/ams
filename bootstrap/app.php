<?php

use App\Admin\Http\Middleware\HandleInertiaRequests as AdminHandleInertiaRequests;
use App\Exceptions\TranslatableException;
use App\Http\Controllers\HealthCheckController;
use App\Http\Middleware\InitializeTenancyByAllowedSubdomain;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\RedactPiiOnPublicRoutes;
use App\Http\Middleware\SetTenantDefaultParameter;
use App\Private\Http\Middleware\HandleInertiaRequests as PrivateHandleInertiaRequests;
use App\Public\Http\Middleware\HandleInertiaRequests as PublicHandleInertiaRequests;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

return Application::configure(basePath: dirname(__DIR__))
    ->withMiddleware(function (Middleware $middleware) {
        PreventRequestsDuringMaintenance::except('/up');

        Authenticate::redirectUsing(function (Request $request) {
            if (str_starts_with($request->path(), 'admin')) {
                return route('admin.login');
            }
            if (str_starts_with($request->path(), 'private')) {
                return route('private.login');
            }

            return route('public.login');
        });

        $middleware->trustProxies(at: '*');

        $middleware->trimStrings(except: [
            'current_password',
            'password',
            'password_confirmation',
        ]);

        $middleware->validateSignatures();

        $middleware->preventRequestForgery(except: [
            'api/*',
        ]);

        $middleware->web(append: [
            AddLinkHeadersForPreloadedAssets::class,
        ], remove: [
            PreventRequestsDuringMaintenance::class,
        ]);

        $middleware->appendToGroup('tenancy', [
            SetTenantDefaultParameter::class,
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByAllowedSubdomain::class,
        ]);

        // Admin

        $middleware->appendToGroup('admin.api', [
            'api',
        ]);

        $middleware->appendToGroup('admin.web', [
            'web',
            AdminHandleInertiaRequests::class,
        ]);

        // Private

        $middleware->appendToGroup('private.api', [
            'api',
            'tenancy',
            PreventRequestsDuringMaintenance::class,
        ]);

        $middleware->appendToGroup('private.web', [
            'web',
            'tenancy',
            PreventRequestsDuringMaintenance::class,
            PrivateHandleInertiaRequests::class,
        ]);

        // Public

        $middleware->appendToGroup('public.api', [
            'api',
            'tenancy',
            PreventRequestsDuringMaintenance::class,
        ]);

        $middleware->appendToGroup('public.web', [
            'web',
            'tenancy',
            PreventRequestsDuringMaintenance::class,
            RedactPiiOnPublicRoutes::class,
            PublicHandleInertiaRequests::class,
        ]);
    })
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        using: function () {
            $centralDomains = config('tenancy.central_domains', []);

            // Health check on every host, without middleware groups.

            Route::get('/up', HealthCheckController::class)->name('health');

            // Admin

            foreach ($centralDomains as $domain) {
                /*
                Route::middleware('admin.api')
                    ->domain($domain)
                    ->name('admin.')
                    ->group(__DIR__.'/../routes/admin/api.php');
                */

                Route::middleware('admin.web')
                    ->domain($domain)
                    ->name('admin.')
                    ->group(__DIR__.'/../routes/admin/web.php');
            }

            // Private

            Route::middleware('private.api')
                ->name('private.api.')->prefix('private/api')
                ->group(__DIR__.'/../routes/private/api.php');

            Route::middleware('private.web')
                ->name('private.')->prefix('private')
                ->group(__DIR__.'/../routes/private/web.php');

            // Public

            /*
            Route::middleware('public.api')
                ->name('public.api.')->prefix('api')
                ->group(__DIR__.'/../routes/public/api.php');
            */

            Route::middleware('public.web')
                ->name('public.')
                ->group(__DIR__.'/../routes/public/web.php');
        }
    )
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->report(function (Throwable $e) {
            if ($e instanceof TranslatableException) {
                return;
            }

            Log::error('Unhandled exception', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'tenant_id' => function_exists('tenant') ? tenant('id') : null,
                'user_id' => auth()->id(),
                'path' => request()?->path(),
            ]);
        });

        $exceptions->render(function (TranslatableException $e, Request $request) {
            $routeName = $request->route()?->getName() ?? '';

            if ($request->header('X-Inertia')) {
                $prefix = match (true) {
                    str_starts_with($routeName, 'admin.') => 'admin.',
                    str_starts_with($routeName, 'private.') => 'private.',
                    default => 'public.',
                };

                $request->session()->flash("{$prefix}error", $e->getMessage());

                return back();
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'error' => $e->getMessage(),
                    'error_key' => $e->translationKey(),
                ], 422);
            }

            return response($e->getMessage(), 500);
        });
    })
    ->create();
