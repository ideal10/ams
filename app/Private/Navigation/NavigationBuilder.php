<?php

namespace App\Private\Navigation;

use App\Private\Authorization\RoutePermissionMap;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Route;

/**
 * Builds the navigation the given user may see, ready to share with
 * Inertia. Links to routes that do not exist or that the user cannot reach
 * are dropped, groups left without links disappear, and dividers never end
 * up leading, trailing or doubled.
 *
 * @phpstan-type NavigationNode array{key: string, label: ?string, href: ?string, action: ?string, divider: bool, children: list<array<string, mixed>>}
 */
class NavigationBuilder
{
    /**
     * @param  list<NavigationItem>|null  $definition
     * @return list<array<string, mixed>>
     */
    public function build(?Authorizable $user, ?array $definition = null): array
    {
        if ($user === null) {
            return [];
        }

        return $this->filter($user, $definition ?? PrivateNavigation::definition());
    }

    /**
     * @param  list<NavigationItem>  $items
     * @return list<array<string, mixed>>
     */
    private function filter(Authorizable $user, array $items): array
    {
        $nodes = [];

        foreach ($items as $item) {
            if ($item->divider) {
                $nodes[] = ['key' => $item->key, 'label' => null, 'href' => null, 'action' => null, 'divider' => true, 'children' => []];

                continue;
            }

            if ($item->children !== []) {
                $children = $this->withoutStrayDividers($this->filter($user, $item->children));

                if ($children !== []) {
                    $nodes[] = ['key' => $item->key, 'label' => $this->label($item), 'href' => null, 'action' => null, 'divider' => false, 'children' => $children];
                }

                continue;
            }

            if ($item->routeName !== null && $this->canReach($user, $item->routeName)
                && ($item->alsoRequires === null || $this->canReach($user, $item->alsoRequires))) {
                $nodes[] = [
                    'key' => $item->key,
                    'label' => $this->label($item),
                    'href' => route($item->routeName, $item->query, false),
                    'action' => $item->action,
                    'divider' => false,
                    'children' => [],
                    'active_paths' => $this->activePaths($item),
                ];
            }
        }

        return $this->withoutStrayDividers($nodes);
    }

    /**
     * Path patterns (`*` for route parameters) of the routes on which the
     * link counts as the current one.
     *
     * @return list<string>
     */
    private function activePaths(NavigationItem $item): array
    {
        return collect($item->activeRoutes)
            ->map(fn (string $name): ?string => Route::getRoutes()->getByName($name)?->uri())
            ->filter()
            ->map(fn (string $uri): string => '/'.preg_replace('/\{[^}]+\}/', '*', $uri))
            ->values()
            ->all();
    }

    private function canReach(Authorizable $user, string $routeName): bool
    {
        if (! Route::has($routeName)) {
            return false;
        }

        if (in_array($routeName, RoutePermissionMap::OPEN_ROUTES, true)) {
            return true;
        }

        $permission = RoutePermissionMap::for($routeName);

        return $permission !== null && $user->can($permission->value);
    }

    private function label(NavigationItem $item): string
    {
        return __('private.navigation.'.$item->key);
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    private function withoutStrayDividers(array $nodes): array
    {
        $cleaned = [];

        foreach ($nodes as $node) {
            $previousIsDivider = $cleaned !== [] && $cleaned[array_key_last($cleaned)]['divider'];

            if ($node['divider'] && ($cleaned === [] || $previousIsDivider)) {
                continue;
            }

            $cleaned[] = $node;
        }

        if ($cleaned !== [] && $cleaned[array_key_last($cleaned)]['divider']) {
            array_pop($cleaned);
        }

        return $cleaned;
    }
}
