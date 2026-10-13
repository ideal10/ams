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
    ) {}

    /**
     * @param  string|null  $action  Client-side action to run instead of
     *                               navigating when the page is embedded.
     */
    public static function link(string $key, string $routeName, ?string $action = null): self
    {
        return new self($key, routeName: $routeName, action: $action);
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
