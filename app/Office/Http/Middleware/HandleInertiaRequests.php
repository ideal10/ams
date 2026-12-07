<?php

namespace App\Office\Http\Middleware;

use App\Http\Middleware\HandleInertiaRequestsBase as Middleware;
use App\Office\Authorization\RoutePermissionMap;
use App\Office\Models\EntitySetting;
use App\Office\Navigation\NavigationBuilder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'office';

    protected string $flashPrefix = 'office.';

    /**
     * Seconds the client keeps the shortcut-search index before asking again.
     */
    private const NAVIGATION_INDEX_TTL = 600;

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // Add any additional shared data specific to the Office portal here.
            'isEmbedded' => $request->has('embedded'),
            'auth' => [
                'user' => $request->user('office'),
                'permissions' => fn (): array => $request->user('office')?->catalogPermissions() ?? [],
                'creatableRoutes' => fn (): array => $this->creatableRoutes($request),
            ],
            'navigation' => fn (): array => app(NavigationBuilder::class)
                ->build($request->user('office'), $request->route()?->getName()),
            // Every reachable link, for the shortcut search. Sent once and kept by
            // the client; keyed per user and refreshed every few minutes so role
            // changes still show up without a reload.
            'navigationIndex' => Inertia::once(fn (): array => app(NavigationBuilder::class)->index($request->user('office')))
                ->as('navigationIndex.'.($request->user('office')?->getKey() ?? 'guest'))
                ->until(self::NAVIGATION_INDEX_TTL),
        ]);
    }

    /**
     * Names of the `*.create` routes the user may open, so "Nuevo" shortcuts on
     * show and edit pages only appear when the server would accept them.
     *
     * @return list<string>
     */
    private function creatableRoutes(Request $request): array
    {
        $user = $request->user('office');

        if ($user === null) {
            return [];
        }

        return collect(RoutePermissionMap::all())
            ->filter(fn ($permission, string $name): bool => str_ends_with($name, '.create') && $user->can($permission->value))
            ->keys()
            ->values()
            ->all();
    }

    /**
     * Office is for the entity's staff: it receives every setting.
     *
     * @return list<string>
     */
    protected function settingAttributes(): array
    {
        return [...EntitySetting::PUBLIC_ATTRIBUTES, 'bank_account', 'payroll_operator', 'persuasive_invoice_template'];
    }
}
