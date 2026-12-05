<?php

namespace App\Site\Support;

use Illuminate\Http\Request;
use Inertia\Ssr\HttpGateway;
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

    protected function ssrIsEnabled(Request $request): bool
    {
        return $request->attributes->get(self::REQUEST_ATTRIBUTE) === true
            && parent::ssrIsEnabled($request);
    }
}
