<?php

namespace App\Site\Http\Middleware;

use App\Site\Support\VisitTracker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts successful page views of the Site, after the response is sent
 * (terminable middleware: runs once per request, unlike app()->terminating(),
 * whose callbacks pile up in a long-lived app such as the tests' or a worker).
 */
class RecordPageView
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->isMethod('GET')
            && $response->getStatusCode() === 200
            && static::isPageView($request, $response)) {
            VisitTracker::record($request);
        }
    }

    /**
     * A full HTML page, or a page the browser moved to without reloading
     * (an Inertia visit, answered as JSON). Inertia partial reloads only
     * refresh some data of the page already counted, so they don't count.
     */
    private static function isPageView(Request $request, Response $response): bool
    {
        if ($request->header('X-Inertia')) {
            return $response->headers->get('X-Inertia') === 'true'
                && ! $request->header('X-Inertia-Partial-Component');
        }

        return str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }
}
