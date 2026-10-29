<?php

namespace App\Private\Http\Middleware;

use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use App\Private\Navigation\NavigationBuilder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'private';

    protected string $flashPrefix = 'private.';

    /**
     * Seconds the client keeps the shortcut-search index before asking again.
     */
    private const NAVIGATION_INDEX_TTL = 600;

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the private subapp here.
            'isEmbedded' => $request->has('embedded'),
            'auth' => [
                'user' => $request->user('private'),
                'permissions' => fn (): array => $request->user('private')?->catalogPermissions() ?? [],
            ],
            'navigation' => fn (): array => app(NavigationBuilder::class)
                ->build($request->user('private'), $request->route()?->getName()),
            // Every reachable link, for the shortcut search. Sent once and kept by
            // the client; keyed per user and refreshed every few minutes so role
            // changes still show up without a reload.
            'navigationIndex' => Inertia::once(fn (): array => app(NavigationBuilder::class)->index($request->user('private')))
                ->as('navigationIndex.'.($request->user('private')?->getKey() ?? 'guest'))
                ->until(self::NAVIGATION_INDEX_TTL),
        ]);
    }
}
