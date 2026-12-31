<?php

namespace App\Office\Navigation;

use App\Enums\OfficeModule;
use App\Office\Authorization\RoutePermissionMap;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;

/**
 * Builds the navigation the given user may see, ready to share with
 * Inertia: the modules they can open and the navbar of the module the
 * current route belongs to. Links to routes that do not exist or that the
 * user cannot reach are dropped, groups left without links disappear, and
 * dividers never end up leading, trailing or doubled. A module only exists
 * for a user who can reach at least one of its links.
 *
 * @phpstan-type NavigationNode array{key: string, label: ?string, href: ?string, divider: bool, children: list<array<string, mixed>>}
 * @phpstan-type ModuleSummary array{key: string, label: string, description: string, icon: string, href: string}
 * @phpstan-type IndexEntry array{key: string, label: string, group: ?string, module: string, module_key: string, href: string}
 */
class NavigationBuilder
{
    /**
     * @param  list<NavigationModule>|null  $modules
     * @return array{module: ModuleSummary|null, modules: list<ModuleSummary>, items: list<array<string, mixed>>}
     */
    public function build(?Authorizable $user, ?string $routeName, ?array $modules = null): array
    {
        $modules ??= OfficeNavigation::modules();

        if ($user === null) {
            return ['module' => null, 'modules' => [], 'items' => []];
        }

        $current = $routeName === null ? null : $this->current($user, $routeName, $modules);

        return [
            'module' => $current === null ? null : $this->summary($current),
            'modules' => $this->modules($user, $modules),
            'items' => $current === null ? [] : $this->items($user, $current),
        ];
    }

    /**
     * The modules the user can open, in navigation order.
     *
     * @param  list<NavigationModule>|null  $modules
     * @return list<ModuleSummary>
     */
    public function modules(Authorizable $user, ?array $modules = null): array
    {
        return collect($modules ?? OfficeNavigation::modules())
            ->filter(fn (NavigationModule $module): bool => $this->canOpen($user, $module))
            ->map(fn (NavigationModule $module): array => $this->summary($module))
            ->values()
            ->all();
    }

    /**
     * The module a route belongs to, when the user can open it.
     *
     * @param  list<NavigationModule>|null  $modules
     */
    public function current(Authorizable $user, string $routeName, ?array $modules = null): ?NavigationModule
    {
        foreach ($modules ?? OfficeNavigation::modules() as $module) {
            if ($module->owns($routeName)) {
                return $this->canOpen($user, $module) ? $module : null;
            }
        }

        return null;
    }

    /**
     * The module's navbar, filtered for the user.
     *
     * @return list<array<string, mixed>>
     */
    public function items(Authorizable $user, NavigationModule $module): array
    {
        return $this->filter($user, $module->items);
    }

    /**
     * Every link the user can reach across modules, flattened for the
     * shortcut search.
     *
     * @return list<IndexEntry>
     */
    public function index(?Authorizable $user): array
    {
        if ($user === null) {
            return [];
        }

        $entries = [];

        foreach (OfficeNavigation::modules() as $module) {
            if (! $this->canOpen($user, $module)) {
                continue;
            }

            foreach ($this->leaves($this->items($user, $module)) as [$leaf, $group]) {
                $entries[] = [
                    'key' => "{$module->key}.{$leaf['key']}",
                    'label' => $leaf['key'] === 'home' ? $module->label() : $leaf['label'],
                    'group' => $group,
                    'module' => $module->label(),
                    'module_key' => $module->key,
                    'href' => $leaf['href'],
                ];
            }
        }

        return $entries;
    }

    /**
     * The links of a navbar at any depth, each with the names of the groups
     * that hold it.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array{0: array<string, mixed>, 1: ?string}>
     */
    private function leaves(array $nodes, ?string $group = null): array
    {
        $leaves = [];

        foreach ($nodes as $node) {
            if ($node['children'] !== []) {
                array_push($leaves, ...$this->leaves($node['children'], $group === null ? $node['label'] : "{$group} › {$node['label']}"));
            } elseif ($node['href'] !== null) {
                $leaves[] = [$node, $group];
            }
        }

        return $leaves;
    }

    /**
     * A module's landing page opens for anyone who can reach one of its
     * links; it has no permission of its own.
     */
    public function canOpenModuleIndex(Authorizable $user, string $routeName): bool
    {
        foreach (OfficeNavigation::modules() as $module) {
            if ($module->indexRoute === $routeName) {
                return $this->canOpen($user, $module);
            }
        }

        return false;
    }

    public function canReach(Authorizable $user, string $routeName): bool
    {
        if (! Route::has($routeName)) {
            return false;
        }

        if (in_array($routeName, RoutePermissionMap::OPEN_ROUTES, true)) {
            return true;
        }

        if (in_array($routeName, RoutePermissionMap::MODULE_INDEX_ROUTES, true)) {
            return $this->canOpenModuleIndex($user, $routeName);
        }

        $permission = RoutePermissionMap::for($routeName);

        return $permission !== null && $user->can($permission->value);
    }

    private function canOpen(Authorizable $user, NavigationModule $module): bool
    {
        return $this->isEnabledForEntity($module)
            && Route::has($module->indexRoute)
            && $this->hasReachableLink($user, $module->items, $module->indexRoute);
    }

    /**
     * Modules listed in {@see OfficeModule} follow the current entity's
     * Pennant flag; the rest (administration) are always enabled.
     */
    private function isEnabledForEntity(NavigationModule $module): bool
    {
        $officeModule = OfficeModule::tryFrom($module->key);
        $entity = tenant()?->entityRecord;

        return $officeModule === null || $entity === null || Feature::for($entity)->active($officeModule->featureName());
    }

    /**
     * @param  list<NavigationItem>  $items
     */
    private function hasReachableLink(Authorizable $user, array $items, string $indexRoute): bool
    {
        foreach ($items as $item) {
            if ($item->children !== [] && $this->hasReachableLink($user, $item->children, $indexRoute)) {
                return true;
            }

            if ($item->routeName !== null && $item->routeName !== $indexRoute && $this->isAllowed($user, $item)) {
                return true;
            }
        }

        return false;
    }

    private function isAllowed(Authorizable $user, NavigationItem $item): bool
    {
        return $item->routeName !== null
            && $this->canReach($user, $item->routeName)
            && ($item->alsoRequires === null || $this->canReach($user, $item->alsoRequires));
    }

    /**
     * @return ModuleSummary
     */
    private function summary(NavigationModule $module): array
    {
        return [
            'key' => $module->key,
            'label' => $module->label(),
            'description' => $module->description(),
            'icon' => $module->icon,
            'href' => route($module->indexRoute, [], false),
        ];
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
                $nodes[] = ['key' => $item->key, 'label' => null, 'href' => null, 'divider' => true, 'children' => []];

                continue;
            }

            if ($item->children !== []) {
                $children = $this->withoutStrayDividers($this->filter($user, $item->children));

                if ($children !== []) {
                    $nodes[] = ['key' => $item->key, 'label' => $this->label($item), 'href' => null, 'divider' => false, 'children' => $children];
                }

                continue;
            }

            if ($this->isAllowed($user, $item)) {
                $nodes[] = [
                    'key' => $item->key,
                    'label' => $this->label($item),
                    'href' => route($item->routeName, $item->query, false),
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

    private function label(NavigationItem $item): string
    {
        return __('office.navigation.'.$item->key);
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
