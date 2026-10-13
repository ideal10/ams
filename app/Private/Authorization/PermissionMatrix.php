<?php

namespace App\Private\Authorization;

use App\Private\Enums\Authorization\Permission;

/**
 * The permission catalog shaped for the role editor: modules, then
 * resources, then the individual permissions, all with Spanish labels.
 */
class PermissionMatrix
{
    /**
     * @return list<array{module: string, label: string, resources: list<array{resource: string, label: string, permissions: list<array{name: string, label: string}>}>}>
     */
    public static function groups(): array
    {
        $groups = [];

        foreach (Permission::grouped() as $module => $resources) {
            $groups[] = [
                'module' => $module,
                'label' => __('private.authorization.modules.'.$module),
                'resources' => array_map(
                    fn (string $resource, array $permissions): array => [
                        'resource' => $resource,
                        'label' => __('private.authorization.resources.'.$resource),
                        'permissions' => array_map(
                            fn (Permission $permission): array => [
                                'name' => $permission->value,
                                'label' => __('private.authorization.actions.'.$permission->action()),
                            ],
                            $permissions,
                        ),
                    ],
                    array_keys($resources),
                    array_values($resources),
                ),
            ];
        }

        return $groups;
    }
}
