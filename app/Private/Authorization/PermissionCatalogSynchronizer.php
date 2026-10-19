<?php

namespace App\Private\Authorization;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\Authorization\Permission as PermissionModel;
use App\Private\Models\Authorization\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Mirrors the code-defined permission catalog into the current tenant
 * database. Idempotent: it creates what is missing, never deletes, and never
 * overwrites permissions a tenant already edited on an existing role.
 */
class PermissionCatalogSynchronizer
{
    public const GUARD = 'private';

    public function sync(): void
    {
        // Seeding the catalog is not a staff decision; keep it out of the audit trail.
        activity()->withoutLogging(fn () => $this->syncCatalog());
    }

    private function syncCatalog(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, self::GUARD);
        }

        foreach (RoleName::cases() as $roleName) {
            $role = Role::findOrCreate($roleName->value, self::GUARD);

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions(array_map(
                    fn (Permission $permission): string => $permission->value,
                    $roleName->defaultPermissions(),
                ));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
