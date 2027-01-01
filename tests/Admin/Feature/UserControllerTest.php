<?php

namespace Tests\Admin\Feature;

use App\Enums\AdminRoleName;
use App\Mail\TemporaryPasswordMail;
use App\Models\AdminUser;
use App\Office\Models\Authorization\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Sistema → Usuarios: Admin accounts, one role each, created with a
 * temporary password the system generates.
 */
class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = AdminUser::factory()->superAdmin()->create(['name' => 'Administrador', 'username' => 'admin']);
        $this->actingAs($this->admin, 'admin');
    }

    private function editorRole(): Role
    {
        $role = Role::create(['name' => 'Editor de contenido', 'guard_name' => AdminRoleName::GUARD]);
        $role->givePermissionTo(collect(['services.view', 'services.create'])->each(fn (string $name) => Permission::findOrCreate($name, AdminRoleName::GUARD))->all());

        return $role;
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'index' => ['GET', 'admin.users.index', 'users.view'],
            'create' => ['GET', 'admin.users.create', 'users.create'],
            'store' => ['POST', 'admin.users.store', 'users.create'],
            'edit' => ['GET', 'admin.users.edit', 'users.update'],
            'update' => ['PUT', 'admin.users.update', 'users.update'],
            'reset password' => ['POST', 'admin.users.reset-password', 'users.password'],
            'destroy' => ['DELETE', 'admin.users.destroy', 'users.delete'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_each_route_needs_its_permission(string $method, string $route, string $permission): void
    {
        $url = route($route, app('router')->getRoutes()->getByName($route)->parameterNames() ? [AdminUser::factory()->create()] : []);

        $this->actingAs(AdminUser::factory()->withPermissions('roles.view', 'roles.create', 'roles.update', 'roles.delete')->create(), 'admin')
            ->json($method, $url)
            ->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions($permission)->create(), 'admin');
        $this->assertNotSame(403, $this->json($method, $url)->getStatusCode());
    }

    public function test_index_lists_users_with_their_role_and_pending_password(): void
    {
        $editor = AdminUser::factory()->mustChangePassword()->create(['name' => 'Editora', 'username' => 'editora']);
        $editor->assignRole($this->editorRole());

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/Index')
                ->has('users', 2)
                ->where('users.0.username', 'admin')
                ->where('users.0.isSuperAdmin', true)
                ->where('users.0.isMe', true)
                ->where('users.1.role', 'Editor de contenido')
                ->where('users.1.pendingPassword', true)
                ->where('users.1.manageable', true)
            );
    }

    public function test_creating_a_user_generates_a_temporary_password_shown_once(): void
    {
        Mail::fake();
        $this->editorRole();

        $this->post(route('admin.users.store'), ['name' => 'Ana', 'username' => 'ana', 'email' => '', 'role' => 'Editor de contenido', 'send_email' => true])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('admin.status', 'Usuario creado.')
            ->assertSessionHas('admin.temporaryPassword', fn (array $shown) => $shown['username'] === 'ana' && $shown['emailed'] === null);

        $user = AdminUser::query()->where('username', 'ana')->sole();
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check(session('admin.temporaryPassword')['password'], $user->password));
        $this->assertSame('Editor de contenido', $user->roleName());
        Mail::assertNothingSent();

        $activity = Activity::query()->where('subject_type', 'admin_user')->where('subject_id', $user->id)->where('event', 'created')->sole();
        $this->assertSame('Editor de contenido', $activity->attribute_changes['attributes']['role']);
        $this->assertArrayNotHasKey('password', $activity->attribute_changes['attributes']);
    }

    public function test_the_temporary_password_can_be_mailed(): void
    {
        Mail::fake();
        $this->editorRole();

        $this->post(route('admin.users.store'), ['name' => 'Ana', 'username' => 'ana', 'email' => 'ana@example.com', 'role' => 'Editor de contenido', 'send_email' => true])
            ->assertSessionHas('admin.temporaryPassword', fn (array $shown) => $shown['emailed'] === true);

        Mail::assertSent(TemporaryPasswordMail::class, fn (TemporaryPasswordMail $mail) => $mail->hasTo('ana@example.com')
            && $mail->password === session('admin.temporaryPassword')['password'] && ! $mail->reset);
    }

    public function test_reset_password_replaces_the_old_one(): void
    {
        Mail::fake();
        $user = AdminUser::factory()->withEmail('ana@example.com')->create();
        $user->assignRole($this->editorRole());
        $oldHash = $user->password;

        $this->post(route('admin.users.reset-password', $user), ['send_email' => true])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('admin.status', 'Clave temporal generada.');

        $user->refresh();
        $this->assertNotSame($oldHash, $user->password);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check(session('admin.temporaryPassword')['password'], $user->password));
        Mail::assertSent(TemporaryPasswordMail::class, fn (TemporaryPasswordMail $mail) => $mail->reset);
    }

    public function test_role_change_is_logged_with_the_user(): void
    {
        $user = AdminUser::factory()->create(['name' => 'Ana']);
        $user->assignRole($this->editorRole());
        Activity::query()->delete();

        $this->put(route('admin.users.update', $user), ['name' => 'Ana', 'username' => $user->username, 'email' => '', 'role' => AdminRoleName::SuperAdmin->value])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('admin.status', 'Usuario actualizado.');

        $this->assertTrue($user->refresh()->isSuperAdmin());
        // One entry: no separate roles_detached / roles_attached rows.
        $activity = Activity::query()->sole();
        $this->assertSame('updated', $activity->event);
        $this->assertSame(['role' => AdminRoleName::SuperAdmin->value], $activity->attribute_changes['attributes']);
        $this->assertSame(['role' => 'Editor de contenido'], $activity->attribute_changes['old']);
    }

    public function test_nobody_changes_their_own_role(): void
    {
        AdminUser::factory()->superAdmin()->create();
        $this->editorRole();

        $this->put(route('admin.users.update', $this->admin), ['name' => 'Administrador', 'username' => 'admin', 'role' => 'Editor de contenido'])
            ->assertSessionHasErrors(['role' => 'No puedes cambiar tu propio rol.']);

        $this->assertTrue($this->admin->refresh()->isSuperAdmin());
    }

    public function test_at_least_one_super_admin_remains(): void
    {
        $other = AdminUser::factory()->superAdmin()->create();
        $this->editorRole();

        $this->put(route('admin.users.update', $other), ['name' => $other->name, 'username' => $other->username, 'role' => 'Editor de contenido'])
            ->assertSessionHasNoErrors();

        // Now the signed-in admin is the last one: nobody else may touch them, and they cannot delete themselves.
        $this->actingAs(AdminUser::factory()->withPermissions('users.view', 'users.update', 'users.delete', 'services.view', 'services.create')->create(), 'admin')
            ->putJson(route('admin.users.update', $this->admin), ['name' => 'Administrador', 'username' => 'admin', 'role' => 'Editor de contenido'])
            ->assertForbidden();

        $this->actingAs($this->admin, 'admin');
        $this->deleteJson(route('admin.users.destroy', $this->admin))->assertForbidden();
        $this->assertTrue($this->admin->refresh()->isSuperAdmin());
    }

    public function test_only_a_super_admin_manages_a_super_admin(): void
    {
        // The list is by name, and the super admin is read from its first row.
        $manager = AdminUser::factory()->withPermissions('users.view', 'users.update', 'users.password', 'users.delete')->create(['name' => 'Zoila']);

        $this->actingAs($manager, 'admin')->get(route('admin.users.edit', $this->admin))
            ->assertForbidden();
        $this->postJson(route('admin.users.reset-password', $this->admin))->assertForbidden();
        $this->deleteJson(route('admin.users.destroy', $this->admin))->assertForbidden();

        $this->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page->where('users.0.manageable', false));
    }

    public function test_roles_with_more_permissions_cannot_be_given(): void
    {
        $this->editorRole();
        $manager = AdminUser::factory()->withPermissions('users.view', 'users.create')->create();

        $this->actingAs($manager, 'admin')->get(route('admin.users.create'))
            ->assertInertia(fn (Assert $page) => $page->where('roles', fn ($roles) => ! collect($roles)->contains('Editor de contenido') && ! collect($roles)->contains(AdminRoleName::SuperAdmin->value)));

        $this->post(route('admin.users.store'), ['name' => 'Ana', 'username' => 'ana', 'role' => 'Editor de contenido'])
            ->assertSessionHasErrors(['role' => 'No puedes asignar un rol con permisos que tú no tienes.']);
        $this->post(route('admin.users.store'), ['name' => 'Ana', 'username' => 'ana', 'role' => AdminRoleName::SuperAdmin->value])
            ->assertSessionHasErrors('role');

        $this->assertNull(AdminUser::query()->where('username', 'ana')->first());
    }

    public function test_only_a_super_admin_changes_their_own_username(): void
    {
        $this->put(route('admin.users.update', $this->admin), ['name' => 'Administrador', 'username' => 'jefe', 'role' => AdminRoleName::SuperAdmin->value])
            ->assertSessionHasNoErrors();
        $this->assertSame('jefe', $this->admin->refresh()->username);

        $role = $this->editorRole();
        $role->givePermissionTo(Permission::findOrCreate('users.view', AdminRoleName::GUARD), Permission::findOrCreate('users.update', AdminRoleName::GUARD));
        $editor = AdminUser::factory()->create(['username' => 'editora']);
        $editor->assignRole($role);

        $this->actingAs($editor, 'admin')->get(route('admin.users.edit', $editor))
            ->assertInertia(fn (Assert $page) => $page->where('user.canChangeUsername', false)->where('user.isMe', true));
        $this->put(route('admin.users.update', $editor), ['name' => 'Editora', 'username' => 'otra', 'role' => 'Editor de contenido'])
            ->assertSessionHasNoErrors();
        $this->assertSame('editora', $editor->refresh()->username);
    }

    public function test_nobody_deletes_their_own_account(): void
    {
        AdminUser::factory()->superAdmin()->create();

        $this->deleteJson(route('admin.users.destroy', $this->admin))->assertForbidden();
        $this->assertModelExists($this->admin);
    }

    public function test_admin_can_delete_a_user(): void
    {
        $user = AdminUser::factory()->create();

        $this->delete(route('admin.users.destroy', $user))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('admin.status', 'Usuario eliminado.');

        $this->assertModelMissing($user);
    }
}
