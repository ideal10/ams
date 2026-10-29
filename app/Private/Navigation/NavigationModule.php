<?php

namespace App\Private\Navigation;

/**
 * One application module (Tesorería, Recursos humanos, ...): its landing
 * page, the route-name prefixes that belong to it and its own navbar. Labels
 * and descriptions live in `lang/es_CO/private.php` under `modules.{key}`.
 */
final readonly class NavigationModule
{
    /**
     * @param  string  $indexRoute  Landing page; reachable when any link of the module is.
     * @param  list<string>  $routePrefixes  Route names starting with one of these belong to the module.
     * @param  string  $icon  Bootstrap Icons name, without the `bi-` prefix.
     * @param  list<NavigationItem>  $items
     */
    public function __construct(
        public string $key,
        public string $indexRoute,
        public array $routePrefixes,
        public string $icon,
        public array $items,
    ) {}

    public function owns(string $routeName): bool
    {
        foreach ($this->routePrefixes as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                return true;
            }
        }

        return false;
    }

    public function label(): string
    {
        return __("private.modules.{$this->key}.label");
    }

    public function description(): string
    {
        return __("private.modules.{$this->key}.description");
    }
}
