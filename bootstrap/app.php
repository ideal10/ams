<?php

use App\Counter\Http\Middleware\HandleInertiaRequests as PublicHandleInertiaRequests;
use App\Exceptions\TranslatableException;
use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\WelcomeController;
use App\Http\Middleware\EnsurePortalIsEnabled;
use App\Http\Middleware\HandleInertiaRequests as AdminHandleInertiaRequests;
use App\Http\Middleware\InitializeTenancyByAllowedSubdomain;
use App\Http\Middleware\LimitFinancieroTokenAttempts;
use App\Http\Middleware\PreventRequestsDuringMaintenance;
use App\Http\Middleware\RedactPiiOnCounterRoutes;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\SetTenantDefaultParameter;
use App\Http\Middleware\SetUserLocale;
use App\Listeners\FailRunningJobOnFatalError;
use App\Office\Http\Middleware\HandleInertiaRequests as OfficeHandleInertiaRequests;
use App\Office\Services\Financiero\Bridge\Inbound\InboundErrors;
use App\Services\Identity\IssuerSettings;
use App\Site\Http\Middleware\HandleInertiaRequests as SiteHandleInertiaRequests;
use App\Site\Support\SiteDomains;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Stancl\Tenancy\Exceptions\NotASubdomainException;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedOnDomainException;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Before the framework registers its own shutdown function.
FailRunningJobOnFatalError::reserveMemory();

return Application::configure(basePath: dirname(__DIR__))
    ->withMiddleware(function (Middleware $middleware) {
        PreventRequestsDuringMaintenance::except('/up');

        Authenticate::redirectUsing(function (Request $request) {
            if (str_starts_with($request->path(), 'admin')) {
                return route('admin.login');
            }
            if (str_starts_with($request->path(), 'office')) {
                return route('office.login');
            }

            return route('counter.login');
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

        // spatie/laravel-permission route middleware, e.g. `permission:services.update,admin`.
        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
            // Signed-in Admin routes: the user's language, and nothing but a
            // new password while they still have a temporary one.
            'user.locale' => SetUserLocale::class,
            'password.temporary' => RequirePasswordChange::class,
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

        // Site (marketing pages on the admin domains, no tenancy)

        $middleware->appendToGroup('site.web', [
            'web',
            SiteHandleInertiaRequests::class,
        ]);

        // Office

        // Laravel sorts Authenticate first; the wrong-token limit has to run before it.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: LimitFinancieroTokenAttempts::class);

        $middleware->appendToGroup('office.api', [
            'api',
            'tenancy',
            PreventRequestsDuringMaintenance::class,
        ]);

        $middleware->appendToGroup('office.web', [
            'web',
            'tenancy',
            PreventRequestsDuringMaintenance::class,
            EnsurePortalIsEnabled::class.':office',
            OfficeHandleInertiaRequests::class,
        ]);

        // Counter

        $middleware->appendToGroup('counter.api', [
            'api',
            'tenancy',
            PreventRequestsDuringMaintenance::class,
        ]);

        $middleware->appendToGroup('counter.web', [
            'web',
            'tenancy',
            PreventRequestsDuringMaintenance::class,
            EnsurePortalIsEnabled::class.':counter',
            RedactPiiOnCounterRoutes::class,
            PublicHandleInertiaRequests::class,
        ]);
    })
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        using: function () {
            $centralDomains = config('tenancy.central_domains', []);
            $adminDomains = SiteDomains::admin();
            $siteDomains = SiteDomains::site();

            // Health check on every host, without middleware groups.

            Route::get('/up', HealthCheckController::class)->name('health');

            // Identity issuer (OpenID Connect for Financiero and the other
            // products). Dark until IDENTITY_ISSUER_ENABLED and
            // IDENTITY_ISSUER_URL are set; registered first so its host's
            // routes win over the apex redirects and the Counter.

            if (IssuerSettings::enabled()) {
                Route::middleware('api')
                    ->domain(IssuerSettings::host())
                    ->prefix(IssuerSettings::pathPrefix())
                    ->name('identity.')
                    ->group(__DIR__.'/../routes/identity/api.php');

                Route::middleware('web')
                    ->domain(IssuerSettings::host())
                    ->prefix(IssuerSettings::pathPrefix())
                    ->name('identity.')
                    ->group(__DIR__.'/../routes/identity/web.php');
            }

            // Admin

            foreach ($adminDomains as $domain) {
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

                // The Site lands dark (App\Site\Support\SiteDomains): until the
                // domain is in APP_SITE_DOMAINS it keeps main's welcome page.
                if (in_array($domain, $siteDomains, true)) {
                    Route::middleware('site.web')
                        ->domain($domain)
                        ->name('site.')
                        ->group(__DIR__.'/../routes/site/web.php');
                } else {
                    Route::middleware('admin.web')
                        ->domain($domain)
                        ->get('/', [WelcomeController::class, 'index'])
                        ->name('admin.welcome');
                }
            }

            // Central domains that do not serve Admin send their apex to the first admin domain.

            foreach (array_diff($centralDomains, $adminDomains) as $domain) {
                Route::domain($domain)->get('/', fn () => redirect()->away(
                    request()->getScheme().'://'.$adminDomains[0],
                    301,
                ))->name('central-apex-redirect.'.$domain);
            }

            // Office

            Route::middleware('office.api')
                ->name('office.api.')->prefix('office/api')
                ->group(__DIR__.'/../routes/office/api.php');

            Route::middleware('office.web')
                ->name('office.')->prefix('office')
                ->group(__DIR__.'/../routes/office/web.php');

            // eCollect ERP agents still configured with the pre-rename URLs, and
            // gateway confirmations of payments that were given those URLs.

            Route::middleware('office.api')
                ->name('office.api.legacy.v1.')->prefix('private/api/v1')
                ->group(function () {
                    require __DIR__.'/../routes/office/electronic-payments.php';
                    require __DIR__.'/../routes/office/ecollect.php';
                });

            // Financiero releases that still call the pre-rename bridge and embed URLs.

            Route::middleware('office.api')
                ->name('office.api.legacy.')->prefix('private/api')
                ->group(__DIR__.'/../routes/office/financiero.php');

            Route::get('private/{path?}', function (Request $request, string $path = '') {
                $query = $request->server('QUERY_STRING');

                return redirect('/office'.($path === '' ? '' : '/'.$path).(in_array($query, [null, ''], true) ? '' : '?'.$query));
            })->where('path', '.*')->name('office.legacy.redirect');

            // Counter

            /*
            Route::middleware('counter.api')
                ->name('counter.api.')->prefix('api')
                ->group(__DIR__.'/../routes/counter/api.php');
            */

            Route::middleware('counter.web')
                ->name('counter.')
                ->group(__DIR__.'/../routes/counter/web.php');
        }
    )
    ->withExceptions(function (Exceptions $exceptions) {
        // An address of no entity is a page that does not exist, not a failure of ours.
        $exceptions->dontReport([TenantCouldNotBeIdentifiedOnDomainException::class, NotASubdomainException::class]);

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

        // Before the others: Financiero's calls are always answered in the bridge's envelope.
        $exceptions->render(fn (Throwable $e, Request $request) => app(InboundErrors::class)->render($e, $request));

        $exceptions->render(function (TranslatableException $e, Request $request) {
            $routeName = $request->route()?->getName() ?? '';

            if ($request->header('X-Inertia')) {
                $prefix = match (true) {
                    str_starts_with($routeName, 'admin.') => 'admin.',
                    str_starts_with($routeName, 'office.') => 'office.',
                    str_starts_with($routeName, 'site.') => 'site.',
                    default => 'counter.',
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

        $exceptions->render(fn (TenantCouldNotBeIdentifiedOnDomainException|NotASubdomainException $e, Request $request) => app(ExceptionHandler::class)
            ->render($request, new NotFoundHttpException(previous: $e)));

        // No permission on an Admin page: an Inertia visit goes back where it
        // was, with a flash message, instead of an error page. Spatie's and
        // the framework's default messages are technical English; messages
        // our own aborts give are kept.

        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() !== 403
                || ! $request->header('X-Inertia')
                || ! str_starts_with($request->route()?->getName() ?? '', 'admin.')) {
                return $response;
            }

            $message = $e instanceof UnauthorizedException || in_array($e->getMessage(), ['', 'This action is unauthorized.'], true)
                ? __('No tienes permiso para esta acción.')
                : $e->getMessage();

            $request->session()->flash('admin.error', $message);

            return back();
        });

        // Pages that don't exist on a Site domain get the Site's 404 page.

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->expectsJson() || ! SiteDomains::servesSite($request->getHost())) {
                return null;
            }

            // The page may be open in another subapp's bundle: reload it in full.
            if ($request->header('X-Inertia')) {
                return Inertia::location($request->fullUrl());
            }

            return SiteHandleInertiaRequests::renderError($request, 404);
        });
    })
    ->create();
