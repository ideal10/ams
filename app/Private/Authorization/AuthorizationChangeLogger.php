<?php

namespace App\Private\Authorization;

use App\Private\Models\Authorization\Permission;
use App\Private\Models\Authorization\Role;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Support\CauserResolver;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;

/**
 * Writes role and permission assignments to the audit trail. Spatie's pivot
 * changes do not touch the model attributes, so `LogsActivity` never sees
 * them. The logger lives outside `app/Listeners` on purpose: it is
 * registered explicitly in `AuthServiceProvider`, and event auto-discovery
 * would otherwise register it a second time.
 */
class AuthorizationChangeLogger
{
    public function roleAttached(RoleAttachedEvent $event): void
    {
        $this->log($event->model, 'roles_attached', 'added_roles', $this->names(Role::class, $event->rolesOrIds));
    }

    public function roleDetached(RoleDetachedEvent $event): void
    {
        $this->log($event->model, 'roles_detached', 'removed_roles', $this->names(Role::class, $event->rolesOrIds));
    }

    public function permissionAttached(PermissionAttachedEvent $event): void
    {
        $this->log($event->model, 'permissions_attached', 'added_permissions', $this->names(Permission::class, $event->permissionsOrIds));
    }

    public function permissionDetached(PermissionDetachedEvent $event): void
    {
        $this->log($event->model, 'permissions_detached', 'removed_permissions', $this->names(Permission::class, $event->permissionsOrIds));
    }

    /**
     * @param  list<string>  $names
     */
    private function log(Model $subject, string $event, string $property, array $names): void
    {
        if ($names === []) {
            return;
        }

        $properties = [$property => $names];

        if (app(CauserResolver::class)->resolve() === null) {
            $properties['source'] = 'system';
        }

        activity('access')
            ->performedOn($subject)
            ->event($event)
            ->withProperties($properties)
            ->log($event);
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return list<string>
     */
    private function names(string $modelClass, mixed $rolesOrIds): array
    {
        $items = is_iterable($rolesOrIds) ? collect($rolesOrIds) : collect([$rolesOrIds]);

        $names = $items->filter(fn ($item) => $item instanceof Model)->map(fn (Model $model) => $model->getAttribute('name'));

        $ids = $items->reject(fn ($item) => $item instanceof Model || $item === null);

        if ($ids->isNotEmpty()) {
            $names = $names->merge($modelClass::query()->whereIn('id', $ids->all())->orWhereIn('name', $ids->all())->pluck('name'));
        }

        return $names->unique()->values()->all();
    }
}
