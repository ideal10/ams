<?php

namespace App\Private\Http\Controllers\Authorization;

use App\Http\Controllers\Controller;
use App\Private\Authorization\PermissionCatalogSynchronizer;
use App\Private\Authorization\PermissionMatrix;
use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\Authorization\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    protected const INERTIA_PREFIX = 'authorization/roles';

    protected const ROUTE_PREFIX = 'private.authorization.roles';

    public function index(): Response
    {
        $roles = Role::query()
            ->where('guard_name', PermissionCatalogSynchronizer::GUARD)
            ->withCount(['users', 'permissions'])
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): array => $this->present($role));

        return Inertia::render(static::INERTIA_PREFIX.'/Index', ['roles' => $roles]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'permissionGroups' => PermissionMatrix::groups(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60', $this->uniqueName()],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(Permission::values())],
        ]);

        $role = Role::create(['name' => $validated['name'], 'guard_name' => PermissionCatalogSynchronizer::GUARD]);
        $role->syncPermissions($validated['permissions'] ?? []);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Rol creado correctamente.');
    }

    public function edit(Role $role): Response
    {
        $this->ensureEditable($role);

        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            'role' => $this->present($role) + ['permissions' => $role->permissions()->pluck('name')],
            'permissionGroups' => PermissionMatrix::groups(),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->ensureEditable($role);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60', $this->uniqueName($role)],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(Permission::values())],
        ]);

        // Built-in roles keep their name: the catalog sync identifies them by it.
        if (RoleName::tryFrom($role->name) === null) {
            $role->update(['name' => $validated['name']]);
        }

        $role->syncPermissions($validated['permissions'] ?? []);

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Rol actualizado correctamente.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->ensureEditable($role);

        if (RoleName::tryFrom($role->name) !== null) {
            throw ValidationException::withMessages(['role' => 'Los roles predeterminados no se pueden eliminar.']);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'No se puede eliminar un rol que tiene usuarios asignados.']);
        }

        $role->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Rol eliminado correctamente.');
    }

    /**
     * The super admin role passes every check on its own and is not editable,
     * so nobody can lock the tenant out of its own administration.
     */
    private function ensureEditable(Role $role): void
    {
        abort_if($role->guard_name !== PermissionCatalogSynchronizer::GUARD, 404);
        abort_if(RoleName::tryFrom($role->name)?->isProtected(), 403);
    }

    private function uniqueName(?Role $ignore = null): Unique
    {
        return Rule::unique('roles', 'name')
            ->where('guard_name', PermissionCatalogSynchronizer::GUARD)
            ->ignore($ignore?->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Role $role): array
    {
        $builtIn = RoleName::tryFrom($role->name);

        return [
            'id' => $role->id,
            'name' => $role->name,
            'label' => $builtIn?->label() ?? $role->name,
            'is_built_in' => $builtIn !== null,
            'is_protected' => $builtIn?->isProtected() ?? false,
            'users_count' => $role->users_count ?? $role->users()->count(),
            'permissions_count' => $role->permissions_count ?? $role->permissions()->count(),
        ];
    }
}
