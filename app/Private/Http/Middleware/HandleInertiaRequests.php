<?php

namespace App\Private\Http\Middleware;

use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use App\Private\Navigation\NavigationBuilder;
use Illuminate\Http\Request;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'private';

    protected string $flashPrefix = 'private.';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the private subapp here.
            'isEmbedded' => $request->has('embedded'),
            'auth' => [
                'user' => $request->user('private'),
                'permissions' => fn (): array => $request->user('private')?->catalogPermissions() ?? [],
            ],
            'navigation' => fn (): array => app(NavigationBuilder::class)->build($request->user('private')),
        ]);
    }
}
