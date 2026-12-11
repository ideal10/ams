<?php

namespace App\Site\Http\Middleware;

use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Models\SupportPhone;
use App\Site\Support\SiteSsrGateway;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inertia for the Site (marketing pages on the admin domains): its own root
 * view and bundle (resources/js/site.ts), rendered on the server (SSR).
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'site';

    protected string $flashPrefix = 'site.';

    public function handle(Request $request, Closure $next): Response
    {
        SiteSsrGateway::enableFor($request);

        return parent::handle($request, $next);
    }

    /**
     * The Site has its own bundle, so an Inertia visit that crosses to or from
     * another subapp (signing out of the Admin, for example) becomes a full
     * page load instead of failing to resolve the page component.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request).'-site';
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Canonical URL and origin for the SEO tags (resources/js/site/components/Seo.vue).
            'location' => fn () => $request->url(),
            'origin' => fn () => $request->getSchemeAndHttpHost(),
            // Footer and floating WhatsApp button, on every Site page.
            'supportPhones' => fn () => SupportPhone::active()->ordered()->get()
                ->map->publicData()->values(),
            // Footer link to the data policy, once one is in force.
            'hasPrivacyPolicy' => fn (): bool => PrivacyPolicyVersion::current() !== null,
        ]);
    }

    /**
     * The Site's error page (404 on an admin domain), from the exception
     * handler in bootstrap/app.php. It may run without this middleware (no
     * route matched) or after another subapp's, so it sets the Site up itself.
     */
    public static function renderError(Request $request, int $status): Response
    {
        $middleware = app(static::class);
        SiteSsrGateway::enableFor($request);

        // The Site is central. A 404 thrown inside `$tenant->run()` (an Admin
        // tenant-scoped lookup) leaves tenancy initialized, since stancl does not
        // end it on exceptions; the Site's shared data must come from central.
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        // No route matched, so the `web` group (and its session) never ran.
        if (! $request->hasSession()) {
            $request->setLaravelSession(app('session')->driver());
        }

        Inertia::setRootView($middleware->rootView);
        Inertia::version($middleware->version($request));
        Inertia::share($middleware->share($request));

        return Inertia::render('Error', ['status' => $status])
            ->toResponse($request)
            ->setStatusCode($status);
    }
}
