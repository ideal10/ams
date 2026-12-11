<?php

namespace App\Http\Controllers;

use App\AdminPermissions;
use App\Enums\AdminRoleName;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Mail\TemporaryPasswordMail;
use App\Models\AdminUser;
use App\Office\Models\Authorization\Role;
use App\TemporaryPassword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Sistema → Usuarios: the Admin accounts. Each has exactly one role and,
 * when created or reset, a temporary password the admin hands over (shown
 * once, optionally mailed) and the user replaces on their first sign-in.
 *
 * Whoever has the "users" permissions cannot climb: they only manage people
 * whose permissions are all within their own (never a Super admin), only
 * give roles within their own permissions, and nobody changes their own
 * role. At least one Super admin always remains.
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var AdminUser $actor */
        $actor = $request->user();

        return Inertia::render('users/Index', [
            'users' => AdminUser::with('roles')->orderBy('name')->get()->map(fn (AdminUser $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->roleName(),
                'isSuperAdmin' => $user->roleName() === AdminRoleName::SuperAdmin->value,
                'pendingPassword' => $user->must_change_password,
                'isMe' => $user->is($actor),
                'manageable' => static::canManage($actor, $user),
            ]),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('users/Form', ['user' => null, 'roles' => $this->roleOptions($request->user())]);
    }

    /**
     * The system picks a temporary password; the admin sees it once (the
     * index's modal) and the new user must replace it on their first sign-in.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $password = TemporaryPassword::generate();

        $user = new AdminUser([
            ...$request->safe()->only(['name', 'username', 'email']),
            'password' => $password,
            'must_change_password' => true,
        ]);
        $user->addAuditChanges(['role' => ['old' => null, 'new' => $request->validated('role')]]);
        $user->save();
        $role = static::adminRoles()->where('name', $request->validated('role'))->firstOrFail();
        RoleController::withoutPivotLog(fn () => $user->assignRole($role));

        return $this->showTemporaryPassword($user, $password, __('Usuario creado.'), $request->boolean('send_email'), reset: false);
    }

    /**
     * A new temporary password for someone who forgot theirs: the old one
     * stops working right away.
     */
    public function resetPassword(Request $request, AdminUser $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);
        $password = TemporaryPassword::generate();

        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ])->save();

        return $this->showTemporaryPassword($user, $password, __('Clave temporal generada.'), $request->boolean('send_email'), reset: true);
    }

    public function edit(Request $request, AdminUser $user): Response
    {
        $this->ensureCanManage($request, $user);

        return Inertia::render('users/Form', [
            'user' => [
                ...$user->only('id', 'name', 'username', 'email'),
                'role' => $user->roleName(),
                'pendingPassword' => $user->must_change_password,
                'isMe' => $user->is($request->user()),
                'canChangeUsername' => $this->canChangeUsername($request->user(), $user),
            ],
            'roles' => $this->roleOptions($request->user()),
        ]);
    }

    public function update(UpdateUserRequest $request, AdminUser $user): RedirectResponse
    {
        $this->ensureCanManage($request, $user);

        // The password is never set here: "Generar clave temporal" does it.
        $data = $request->safe()->only(['name', 'username', 'email']);
        if (! $this->canChangeUsername($request->user(), $user)) {
            unset($data['username']);
        }

        $oldRole = $user->roleName();
        $newRole = $request->validated('role');
        if ($newRole !== $oldRole) {
            $this->ensureRoleCanChange($request, $user, $oldRole);
            $user->addAuditChanges(['role' => ['old' => $oldRole, 'new' => $newRole]]);
        }

        $user->update($data);
        $role = static::adminRoles()->where('name', $newRole)->firstOrFail();
        RoleController::withoutPivotLog(fn () => $user->syncRoles([$role]));
        $user->flushAuditChanges();

        return to_route('admin.users.index')->with('admin.status', __('Usuario actualizado.'));
    }

    public function destroy(Request $request, AdminUser $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 403, __('No puedes eliminar tu propia cuenta.'));
        $this->ensureCanManage($request, $user);

        if ($user->isSuperAdmin() && static::superAdminCount() <= 1) {
            return back()->with('admin.status', __('Debe quedar al menos un Super admin.'));
        }

        $user->delete();

        return to_route('admin.users.index')->with('admin.status', __('Usuario eliminado.'));
    }

    /**
     * Only a Super admin gives the Super admin role; anyone else only roles
     * within their own permissions (no promoting someone above yourself).
     */
    public static function canAssign(AdminUser $actor, Role $role): bool
    {
        return $role->name === AdminRoleName::SuperAdmin->value
            ? $actor->isSuperAdmin()
            : AdminPermissions::within($actor, $role->permissions->pluck('name'));
    }

    /**
     * The Admin roles (the `admin` guard; Office roles live in the tenants).
     *
     * @return Builder<Role>
     */
    public static function adminRoles(): Builder
    {
        return Role::query()->where('guard_name', AdminRoleName::GUARD);
    }

    /**
     * Users with the "users" permissions only manage people at or below
     * their level: never a Super admin, never someone whose role has
     * permissions they lack (a temporary password would hand them that
     * account).
     */
    private static function canManage(AdminUser $actor, AdminUser $user): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        return ! $user->isSuperAdmin() && AdminPermissions::within($actor, $user->getAllPermissions()->pluck('name'));
    }

    private function ensureCanManage(Request $request, AdminUser $user): void
    {
        abort_unless(static::canManage($request->user(), $user), 403, $user->isSuperAdmin()
            ? __('Solo un Super admin puede modificar a otro Super admin.')
            : __('Este usuario tiene permisos que tú no tienes.'));
    }

    /** Their own username only a Super admin changes (AdminUser::canChangeOwnUsername()). */
    private function canChangeUsername(AdminUser $actor, AdminUser $user): bool
    {
        return ! $user->is($actor) || $actor->canChangeOwnUsername();
    }

    /**
     * Nobody changes their own role (they could lock themselves out), and
     * at least one Super admin must remain.
     */
    private function ensureRoleCanChange(Request $request, AdminUser $user, ?string $oldRole): void
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['role' => __('No puedes cambiar tu propio rol.')]);
        }

        if ($oldRole === AdminRoleName::SuperAdmin->value && static::superAdminCount() <= 1) {
            throw ValidationException::withMessages(['role' => __('Debe quedar al menos un Super admin.')]);
        }
    }

    private static function superAdminCount(): int
    {
        return AdminUser::role(AdminRoleName::SuperAdmin->value, AdminRoleName::GUARD)->count();
    }

    /**
     * Role names to offer, Super admin first; only a Super admin can give
     * that role.
     *
     * @return list<string>
     */
    private function roleOptions(AdminUser $actor): array
    {
        return static::adminRoles()->with('permissions')->orderBy('name')->get()
            ->filter(fn (Role $role): bool => static::canAssign($actor, $role))
            ->sortByDesc(fn (Role $role): bool => $role->name === AdminRoleName::SuperAdmin->value)
            ->pluck('name')->values()->all();
    }

    /**
     * The index's modal shows the password once, and says whether it also
     * went out by email (when asked for and the account has one).
     */
    private function showTemporaryPassword(AdminUser $user, string $password, string $status, bool $sendEmail, bool $reset): RedirectResponse
    {
        return to_route('admin.users.index')
            ->with('admin.status', $status)
            ->with('admin.temporaryPassword', [
                'name' => $user->name,
                'username' => $user->username,
                'password' => $password,
                'email' => $user->email,
                'emailed' => $sendEmail && filled($user->email) ? $this->mailTemporaryPassword($user, $password, $reset) : null,
            ]);
    }

    /** Whether the mail server took the message. */
    private function mailTemporaryPassword(AdminUser $user, string $password, bool $reset): bool
    {
        try {
            Mail::to($user)->locale($user->locale ?? config('app.locale'))
                ->send(new TemporaryPasswordMail($user, $password, $reset));

            return true;
        } catch (Throwable $e) {
            Log::warning('Temporary password mail failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
