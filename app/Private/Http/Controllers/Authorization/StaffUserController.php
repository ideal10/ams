<?php

namespace App\Private\Http\Controllers\Authorization;

use App\Http\Controllers\Controller;
use App\Private\Authorization\PermissionCatalogSynchronizer;
use App\Private\Enums\Authorization\RoleName;
use App\Private\Models\Authorization\Role;
use App\Private\Models\PrivateUser;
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
        $users = PrivateUser::query()
            ->with('roles:id,name')
            ->orderBy('name')
            ->paginate(15)
            ->through(fn (PrivateUser $user): array => [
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

    public function update(Request $request, PrivateUser $privateUser): RedirectResponse
    {
        $validated = $request->validate([
            'roles' => ['array'],
            'roles.*' => [Rule::exists('roles', 'name')->where('guard_name', PermissionCatalogSynchronizer::GUARD)],
        ]);

        $roles = $validated['roles'] ?? [];
        $superAdmin = RoleName::SuperAdmin->value;

        if ($privateUser->hasRole($superAdmin) && ! in_array($superAdmin, $roles, true)) {
            $this->ensureSuperAdminCanBeRemoved($request, $privateUser);
        }

        // Add and remove only what changed: `syncRoles` detaches everything and
        // re-attaches, which would put roles that did not change into the audit trail.
        $current = $privateUser->getRoleNames()->all();

        foreach (array_diff($current, $roles) as $removed) {
            $privateUser->removeRole($removed);
        }

        foreach (array_diff($roles, $current) as $added) {
            $privateUser->assignRole($added);
        }

        return back()->with('private.success', 'Roles actualizados correctamente.');
    }

    private function ensureSuperAdminCanBeRemoved(Request $request, PrivateUser $target): void
    {
        if ($request->user('private')?->is($target)) {
            throw ValidationException::withMessages(['roles' => 'No puede quitarse a sí mismo el rol de superadministrador.']);
        }

        $otherSuperAdmins = PrivateUser::role(RoleName::SuperAdmin->value)->whereKeyNot($target->getKey())->exists();

        if (! $otherSuperAdmins) {
            throw ValidationException::withMessages(['roles' => 'Debe quedar al menos un superadministrador.']);
        }
    }
}
