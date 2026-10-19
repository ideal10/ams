<?php

namespace App\Private\Navigation;

/**
 * One node of the staff navigation tree: a link to a named route, a group of
 * items, or a divider. Permissions are not declared here; a link is allowed
 * exactly when its route is (see `RoutePermissionMap`), so the menu and the
 * route middleware cannot disagree.
 */
final readonly class NavigationItem
{
    /**
     * @param  list<NavigationItem>  $children
     */
    private function __construct(
        public string $key,
        public ?string $routeName = null,
        public ?string $action = null,
        public array $children = [],
        public bool $divider = false,
        public array $query = [],
        public ?string $alsoRequires = null,
        public array $activeRoutes = [],
    ) {}

    /**
     * @param  string|null  $action  Client-side action to run instead of
     *                               navigating when the page is embedded.
     * @param  array<string, string>  $query  Query string added to the link.
     * @param  string|null  $alsoRequires  A second route the user must be able to
     *                                     reach, for links that only lead on to it
     *                                     (a property picker that continues to a
     *                                     per-property page).
     * @param  list<string>  $activeRoutes  Other routes (typically per-record pages
     *                                      the link leads to) on which the link is
     *                                      highlighted as the current one.
     */
    public static function link(string $key, string $routeName, ?string $action = null, array $query = [], ?string $alsoRequires = null, array $activeRoutes = []): self
    {
        return new self($key, routeName: $routeName, action: $action, query: $query, alsoRequires: $alsoRequires, activeRoutes: $activeRoutes);
    }

    /**
     * @param  list<NavigationItem>  $children
     */
    public static function group(string $key, array $children): self
    {
        return new self($key, children: $children);
    }

    public static function divider(): self
    {
        return new self('divider', divider: true);
    }
}
