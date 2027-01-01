<?php

namespace App\Site\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Ssr\HttpGateway;
use Inertia\Ssr\Response;
use Inertia\Ssr\SsrState;

/**
 * Inertia's SSR gateway, limited to the Site: its pages are rendered on the
 * server for search engines and link previews (resources/js/ssr.ts). Admin,
 * Private and Public are rendered in the browser only, and their pages are
 * not in the SSR bundle. Bound in AppServiceProvider.
 */
class SiteSsrGateway extends HttpGateway
{
    /** Request attribute set by the Site's Inertia middleware and its 404 page. */
    public const REQUEST_ATTRIBUTE = 'site.ssr';

    /** Seconds a page waits for the SSR process before the browser draws it instead. */
    private const int TIMEOUT = 3;

    /**
     * Render this request on the server. Inertia keeps the SSR result in a
     * scoped SsrState; a long-lived process (a worker, the tests) handles
     * several requests with one container, so it is reset here for each one.
     */
    public static function enableFor(Request $request): void
    {
        $request->attributes->set(self::REQUEST_ATTRIBUTE, true);
        app()->forgetInstance(SsrState::class);
    }

    /**
     * Inertia sends its request with Laravel's 30 seconds and no way to change
     * them, so a process that hangs without dying would hold every page.
     */
    public function dispatch(array $page, ?Request $request = null): ?Response
    {
        Http::globalOptions(['timeout' => self::TIMEOUT]);

        try {
            return parent::dispatch($page, $request);
        } finally {
            Http::globalOptions([]);
        }
    }

    protected function ssrIsEnabled(Request $request): bool
    {
        return $request->attributes->get(self::REQUEST_ATTRIBUTE) === true
            && parent::ssrIsEnabled($request);
    }
}
