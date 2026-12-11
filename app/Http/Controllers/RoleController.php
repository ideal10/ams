<?php

namespace App\Http\Controllers;

use App\AdminPermissions;
use App\Enums\AdminRoleName;
use App\Models\AdminUser;
use App\Office\Models\Authorization\Role;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sistema → Roles: a role is a name plus the ticked cells of the
 * permissions matrix (App\AdminPermissions). Whoever has the "roles"
 * permissions cannot climb:
 *
 * - they cannot edit or delete the role they have themselves;
 * - they can only grant permissions they have, so they can only touch
 *   roles whose permissions are all within their own;
 * - nobody edits or deletes the Super admin role, and only a Super admin
 *   gives it to someone (UserController).
 *
 * A role still assigned to someone cannot be deleted. Permission changes
 * are logged with the role, as the old and new permission lists.
 */
class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var AdminUser $actor */
        $actor = $request->user();

        $roles = UserController::adminRoles()->with('permissions')->withCount(['users', 'permissions'])->orderBy('name')->get()
            ->sortByDesc(fn (Role $role): bool => static::isSuperAdminRole($role))
            ->values();

        return Inertia::render('roles/Index', [
            'roles' => $roles->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'usersCount' => $role->users_count,
                'summary' => static::isSuperAdminRole($role) ? null : AdminPermissions::describe($role->permissions->pluck('name')),
                'isSuperAdmin' => static::isSuperAdminRole($role),
                'editable' => $this->canEdit($actor, $role),
                'isMine' => $actor->hasRole($role),
            ]),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->ensureCanGrant($request, $data['permissions']);

        $role = new Role(['name' => $data['name'], 'guard_name' => AdminRoleName::GUARD]);
        $this->addPermissionChanges($role, null, AdminPermissions::describe($data['permissions']));
        $role->save();
        static::withoutPivotLog(fn () => $role->syncPermissions($data['permissions']));

        return to_route('admin.roles.index')->with('admin.status', __('Rol creado.'));
    }

    public function edit(Request $request, Role $role): Response
    {
        $this->ensureCanEdit($request, $role);

        return $this->form($request, $role);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->ensureCanEdit($request, $role);

        $data = $this->validated($request, $role);
        $this->ensureCanGrant($request, $data['permissions']);

        $before = AdminPermissions::describe($role->permissions->pluck('name'));
        $after = AdminPermissions::describe($data['permissions']);
        if ($before !== $after) {
            $this->addPermissionChanges($role, $before, $after);
        }

        $role->update(['name' => $data['name']]);
        static::withoutPivotLog(fn () => $role->syncPermissions($data['permissions']));
        $role->flushAuditChanges();

        return to_route('admin.roles.index')->with('admin.status', __('Rol actualizado.'));
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $this->ensureCanEdit($request, $role);

        if ($role->users()->exists()) {
            return back()->with('admin.status', __('No se puede eliminar un rol asignado a usuarios. Cámbiales el rol primero.'));
        }

        $role->delete();

        return to_route('admin.roles.index')->with('admin.status', __('Rol eliminado.'));
    }

    /**
     * Run a role or permission sync without AuthorizationChangeLogger's
     * separate pivot entries: the Admin logs the change on the role's (or
     * user's) own activity instead, as one before/after list.
     */
    public static function withoutPivotLog(Closure $sync): void
    {
        activity()->withoutLogging($sync);
    }

    private static function isSuperAdminRole(Role $role): bool
    {
        return $role->name === AdminRoleName::SuperAdmin->value;
    }

    /** The pivot changes go with the role's own activity (AuditsChanges). */
    private function addPermissionChanges(Role $role, ?string $before, ?string $after): void
    {
        $role->addAuditChanges(['permissions' => ['old' => $before, 'new' => $after]]);
    }

    /**
     * Not the Super admin role, not your own role, and (unless you are a
     * Super admin) only roles whose permissions you all have yourself.
     */
    private function canEdit(AdminUser $actor, Role $role): bool
    {
        if (static::isSuperAdminRole($role) || $actor->hasRole($role)) {
            return false;
        }

        return AdminPermissions::within($actor, $role->permissions->pluck('name'));
    }

    private function ensureCanEdit(Request $request, Role $role): void
    {
        abort_unless($role->guard_name === AdminRoleName::GUARD, 404);
        abort_if(static::isSuperAdminRole($role), 403, __('El rol Super admin no se puede modificar.'));
        abort_if($request->user()->hasRole($role), 403, __('No puedes modificar tu propio rol.'));
        abort_unless($this->canEdit($request->user(), $role), 403, __('Este rol tiene permisos que tú no tienes.'));
    }

    /**
     * The permissions this user may put in a role.
     *
     * @return list<string>
     */
    private function grantable(AdminUser $actor): array
    {
        return $actor->isSuperAdmin()
            ? AdminPermissions::all()
            : $actor->getAllPermissions()->pluck('name')->values()->all();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function ensureCanGrant(Request $request, array $permissions): void
    {
        $extra = array_diff($permissions, $this->grantable($request->user()));

        if ($extra !== []) {
            throw ValidationException::withMessages([
                'permissions' => __('No puedes dar permisos que tú no tienes: :list.', ['list' => AdminPermissions::describe($extra)]),
            ]);
        }
    }

    private function form(Request $request, ?Role $role): Response
    {
        return Inertia::render('roles/Form', [
            'role' => $role ? [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissions->pluck('name')->values(),
            ] : null,
            'sections' => AdminPermissions::sections(),
            'actions' => AdminPermissions::actionLabels(),
            // Cells outside these are shown locked.
            'grantable' => $this->grantable($request->user()),
        ]);
    }

    /**
     * A ticked create/update/delete implies view: the section must be
     * reachable to use them.
     *
     * @return array{name: string, permissions: list<string>}
     */
    private function validated(Request $request, ?Role $role = null): array
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'name')->where('guard_name', AdminRoleName::GUARD)->ignore($role?->id),
                Rule::notIn([AdminRoleName::SuperAdmin->value]),
            ],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(AdminPermissions::all())],
        ]);

        $permissions = collect($data['permissions'] ?? []);
        $implied = $permissions
            ->map(fn (string $name): string => explode('.', $name)[0].'.view')
            ->filter(fn (string $name): bool => in_array($name, AdminPermissions::all(), true));

        return [
            'name' => trim($data['name']),
            'permissions' => $permissions->merge($implied)->unique()->values()->all(),
        ];
    }
}
