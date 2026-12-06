<?php

namespace App\Office\Http\Controllers\Authorization;

use App\Http\Controllers\Controller;
use App\Office\Authorization\PermissionCatalogSynchronizer;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Authorization\Role;
use App\Office\Models\OfficeUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffUserController extends Controller
{
    public function index(): Response
    {
        $users = OfficeUser::query()
            ->with('roles:id,name')
            ->orderBy('name')
            ->paginate(15)
            ->through(fn (OfficeUser $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'roles' => $user->roles->pluck('name')->values(),
            ]);

        $roles = Role::query()
            ->where('guard_name', PermissionCatalogSynchronizer::GUARD)
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role): array => [
                'name' => $role->name,
                'label' => RoleName::tryFrom($role->name)?->label() ?? $role->name,
            ]);

        return Inertia::render('authorization/users/Index', ['users' => $users, 'roles' => $roles]);
    }

    public function update(Request $request, OfficeUser $officeUser): RedirectResponse
    {
        $validated = $request->validate([
            'roles' => ['array'],
            'roles.*' => [Rule::exists('roles', 'name')->where('guard_name', PermissionCatalogSynchronizer::GUARD)],
        ]);

        $roles = $validated['roles'] ?? [];
        $superAdmin = RoleName::SuperAdmin->value;

        if ($officeUser->hasRole($superAdmin) && ! in_array($superAdmin, $roles, true)) {
            $this->ensureSuperAdminCanBeRemoved($request, $officeUser);
        }

        // Add and remove only what changed: `syncRoles` detaches everything and
        // re-attaches, which would put roles that did not change into the audit trail.
        $current = $officeUser->getRoleNames()->all();

        foreach (array_diff($current, $roles) as $removed) {
            $officeUser->removeRole($removed);
        }

        foreach (array_diff($roles, $current) as $added) {
            $officeUser->assignRole($added);
        }

        return back()->with('office.success', 'Roles actualizados correctamente.');
    }

    private function ensureSuperAdminCanBeRemoved(Request $request, OfficeUser $target): void
    {
        if ($request->user('private')?->is($target)) {
            throw ValidationException::withMessages(['roles' => 'No puede quitarse a sí mismo el rol de superadministrador.']);
        }

        $otherSuperAdmins = OfficeUser::role(RoleName::SuperAdmin->value)->whereKeyNot($target->getKey())->exists();

        if (! $otherSuperAdmins) {
            throw ValidationException::withMessages(['roles' => 'Debe quedar al menos un superadministrador.']);
        }
    }
}
