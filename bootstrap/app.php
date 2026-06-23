<?php

use App\Admin\Http\Middleware\HandleInertiaRequests as AdminHandleInertiaRequests;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\RedactPiiOnPublicRoutes;
use App\Http\Middleware\SetTenantDefaultParameter;
use App\Private\Http\Middleware\HandleInertiaRequests as PrivateHandleInertiaRequests;
use App\Public\Http\Middleware\HandleInertiaRequests as PublicHandleInertiaRequests;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

return Application::configure(basePath: dirname(__DIR__))
    ->withMiddleware(function (Middleware $middleware) {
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
            InitializeTenancyBySubdomain::class,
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
        health: '/up',
        using: function () {
            $centralDomains = config('tenancy.central_domains', []);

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
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (in_array('public', $e->guards())) {
                return redirect()->route('public.login');
            } elseif (in_array('private', $e->guards())) {
                return redirect()->route('private.login');
            } elseif (in_array('admin', $e->guards())) {
                return redirect()->route('admin.login');
            }
        });
    })
    ->create();
