<?php

namespace App;

use App\Enums\AdminRoleName;
use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The Admin roles matrix (ported from ideal-10.com's `Permissions`): one
 * permission per section and action, named "{section}.{action}"
 * (services.view, services.create, ...) on the `admin` guard. The sections
 * are the `AdminNavigation` items that declare a `permission`, so a new
 * section only needs to be added there, then `app:sync-admin-permissions`.
 *
 * Reordering and switching on/off count as "update". Users also have
 * "password": generating a temporary password.
 */
class AdminPermissions
{
    /**
     * Every matrix column; "password" (temporary password) is only for users,
     * "publish" only for the data policy, "notify" (the mail about each new
     * contact message) only for contact messages.
     */
    public const ACTIONS = ['view', 'create', 'update', 'delete', 'password', 'publish', 'notify'];

    /** What a section offers unless it says otherwise. */
    public const DEFAULT_ACTIONS = ['view', 'create', 'update', 'delete'];

    /**
     * Column headings of the matrix.
     *
     * @return array<string, string>
     */
    public static function actionLabels(): array
    {
        return [
            'view' => __('Ver'),
            'create' => __('Crear'),
            'update' => __('Editar'),
            'delete' => __('Eliminar'),
            'password' => __('Clave temporal'),
            'publish' => __('Publicar'),
            'notify' => __('Recibir correo'),
        ];
    }

    /**
     * The matrix rows, in sidebar order.
     *
     * @return list<array{key: string, label: string, group: string, actions: list<string>}>
     */
    public static function sections(): array
    {
        $sections = [];

        foreach (AdminNavigation::groups() as $group) {
            foreach ($group['items'] as $item) {
                // An item sharing an earlier item's permissions (Tenants) adds no row.
                if (isset($item['permission']) && ! ($item['superAdmin'] ?? false) && ! in_array($item['permission'], array_column($sections, 'key'), true)) {
                    $sections[] = [
                        'key' => $item['permission'],
                        'label' => $item['label'],
                        'group' => $group['label'],
                        'actions' => $item['actions'] ?? self::DEFAULT_ACTIONS,
                    ];
                }
            }
        }

        return $sections;
    }

    /**
     * Every permission name.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return collect(static::sections())
            ->flatMap(fn (array $section) => array_map(fn (string $action): string => "{$section['key']}.{$action}", $section['actions']))
            ->values()
            ->all();
    }

    /**
     * "Servicios: ver, editar · Clientes: ver", for the audit log; null when
     * there are none.
     *
     * @param  iterable<string>  $names
     */
    public static function describe(iterable $names): ?string
    {
        $names = collect($names);
        $actions = static::actionLabels();

        $parts = collect(static::sections())
            ->map(function (array $section) use ($names, $actions): ?string {
                $granted = array_filter($section['actions'], fn (string $action): bool => $names->contains("{$section['key']}.{$action}"));

                return $granted === [] ? null
                    : $section['label'].': '.collect($granted)->map(fn (string $action): string => mb_strtolower($actions[$action]))->join(', ');
            })
            ->filter();

        return $parts->isEmpty() ? null : $parts->join(' · ');
    }

    /**
     * Whether these permissions are all within the actor's own: the limit for
     * what someone may grant (roles) or take over (users). Always true for
     * the Super admin.
     *
     * @param  iterable<string>  $names
     */
    public static function within(AdminUser $actor, iterable $names): bool
    {
        return $actor->isSuperAdmin()
            || collect($names)->diff($actor->getAllPermissions()->pluck('name'))->isEmpty();
    }

    /**
     * Creates the missing permissions and the Super admin role, without
     * logging: neither is a user's action. Never deletes. Safe to run on
     * every deploy.
     */
    public static function sync(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $permissionClass = $registrar->getPermissionClass();
        $roleClass = $registrar->getRoleClass();

        activity()->withoutLogging(fn () => DB::transaction(function () use ($permissionClass, $roleClass): void {
            foreach (static::all() as $name) {
                $permissionClass::findOrCreate($name, AdminRoleName::GUARD);
            }

            $roleClass::findOrCreate(AdminRoleName::SuperAdmin->value, AdminRoleName::GUARD);
        }));

        $registrar->forgetCachedPermissions();
    }
}
