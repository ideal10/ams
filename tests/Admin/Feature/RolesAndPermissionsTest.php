<?php

namespace Tests\Admin\Feature;

use App\AdminPermissions;
use App\Enums\AdminRoleName;
use App\Models\AdminUser;
use App\Office\Models\Authorization\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Sistema → Roles: named sets of section permissions (the matrix in
 * roles/Form). Nobody edits the Super admin role or their own role, and
 * nobody grants what they do not have.
 */
class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        AdminPermissions::sync();
        $this->admin = AdminUser::factory()->superAdmin()->create();
        $this->actingAs($this->admin, 'admin');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function role(string $name, array $permissions): Role
    {
        $role = Role::create(['name' => $name, 'guard_name' => AdminRoleName::GUARD]);
        $role->syncPermissions($permissions);

        return $role;
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'index' => ['GET', 'admin.roles.index', 'roles.view'],
            'create' => ['GET', 'admin.roles.create', 'roles.create'],
            'store' => ['POST', 'admin.roles.store', 'roles.create'],
            'edit' => ['GET', 'admin.roles.edit', 'roles.update'],
            'update' => ['PUT', 'admin.roles.update', 'roles.update'],
            'destroy' => ['DELETE', 'admin.roles.destroy', 'roles.delete'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_each_route_needs_its_permission(string $method, string $route, string $permission): void
    {
        $url = route($route, app('router')->getRoutes()->getByName($route)->parameterNames() ? [$this->role('Otro', [])] : []);

        $this->actingAs(AdminUser::factory()->withPermissions('users.view', 'users.create', 'users.update', 'users.delete')->create(), 'admin')
            ->json($method, $url)
            ->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions($permission)->create(), 'admin');
        $this->assertNotSame(403, $this->json($method, $url)->getStatusCode());
    }

    public function test_index_lists_the_super_admin_first_with_a_summary(): void
    {
        $editor = $this->role('Editor de contenido', ['services.view', 'services.update']);
        AdminUser::factory()->create()->assignRole($editor);

        $this->get(route('admin.roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('roles/Index')
                ->where('roles.0.name', AdminRoleName::SuperAdmin->value)
                ->where('roles.0.editable', false)
                ->where('roles.0.isMine', true)
                ->where('roles.1.name', 'Editor de contenido')
                ->where('roles.1.usersCount', 1)
                ->where('roles.1.summary', AdminPermissions::describe(['services.view', 'services.update']))
                ->where('roles.1.editable', true)
            );
    }

    public function test_form_sends_the_matrix_and_what_can_be_granted(): void
    {
        $this->get(route('admin.roles.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('roles/Form')
                ->where('role', null)
                ->has('sections', count(AdminPermissions::sections()))
                ->where('actions', AdminPermissions::actionLabels())
                ->where('grantable', AdminPermissions::all())
            );
    }

    public function test_creating_a_role_adds_the_implied_view_and_logs_the_permissions(): void
    {
        $this->post(route('admin.roles.store'), ['name' => 'Editor', 'permissions' => ['services.update', 'clients.view']])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('admin.status', 'Rol creado.');

        $role = Role::findByName('Editor', AdminRoleName::GUARD);
        $this->assertEqualsCanonicalizing(['services.update', 'services.view', 'clients.view'], $role->permissions->pluck('name')->all());

        $activity = Activity::query()->where('subject_type', 'role')->where('subject_id', $role->id)->where('event', 'created')->sole();
        $this->assertSame(AdminPermissions::describe($role->permissions->pluck('name')), $activity->attribute_changes['attributes']['permissions']);
    }

    public function test_permission_changes_are_logged_with_old_and_new_lists(): void
    {
        $role = $this->role('Editor', ['services.view']);
        Activity::query()->delete();

        $this->put(route('admin.roles.update', $role), ['name' => 'Editor', 'permissions' => ['services.view', 'clients.view']])
            ->assertSessionHas('admin.status', 'Rol actualizado.');

        $activity = Activity::query()->sole();
        $this->assertSame('updated', $activity->event);
        $this->assertSame(AdminPermissions::describe(['services.view']), $activity->attribute_changes['old']['permissions']);
        $this->assertSame(AdminPermissions::describe(['services.view', 'clients.view']), $activity->attribute_changes['attributes']['permissions']);
    }

    public function test_saving_without_changes_logs_nothing(): void
    {
        $role = $this->role('Editor', ['services.view']);
        Activity::query()->delete();

        $this->put(route('admin.roles.update', $role), ['name' => 'Editor', 'permissions' => ['services.view']])->assertSessionHasNoErrors();

        $this->assertSame(0, Activity::query()->count());
    }

    public function test_unknown_permissions_and_the_super_admin_name_are_rejected(): void
    {
        $this->post(route('admin.roles.store'), ['name' => 'X', 'permissions' => ['nope.view']])->assertSessionHasErrors('permissions.0');
        $this->post(route('admin.roles.store'), ['name' => AdminRoleName::SuperAdmin->value, 'permissions' => []])->assertSessionHasErrors('name');
    }

    public function test_the_super_admin_role_and_your_own_role_cannot_be_edited(): void
    {
        $superAdmin = Role::findByName(AdminRoleName::SuperAdmin->value, AdminRoleName::GUARD);

        $this->getJson(route('admin.roles.edit', $superAdmin))->assertForbidden();
        $this->deleteJson(route('admin.roles.destroy', $superAdmin))->assertForbidden();

        $manager = AdminUser::factory()->withPermissions('roles.view', 'roles.update')->create();
        $this->actingAs($manager, 'admin')->getJson(route('admin.roles.edit', $manager->roles->first()))->assertForbidden();
    }

    public function test_nobody_grants_what_they_do_not_have(): void
    {
        $manager = AdminUser::factory()->withPermissions('roles.view', 'roles.create', 'roles.update', 'services.view')->create();
        $wider = $this->role('Amplio', ['users.view']);

        $this->actingAs($manager, 'admin')->get(route('admin.roles.create'))
            ->assertInertia(fn (Assert $page) => $page->where('grantable', fn ($grantable) => collect($grantable)->sort()->values()->all() === ['roles.create', 'roles.update', 'roles.view', 'services.view']));

        $this->post(route('admin.roles.store'), ['name' => 'Nuevo', 'permissions' => ['services.view', 'users.view']])
            ->assertSessionHasErrors('permissions');
        $this->assertNull(Role::query()->where('name', 'Nuevo')->first());

        $this->getJson(route('admin.roles.edit', $wider))->assertForbidden();
        $this->get(route('admin.roles.index'))
            ->assertInertia(fn (Assert $page) => $page->where('roles.1.name', 'Amplio')->where('roles.1.editable', false));
    }

    public function test_a_role_in_use_cannot_be_deleted(): void
    {
        $role = $this->role('Editor', ['services.view']);
        AdminUser::factory()->create()->assignRole($role);

        $this->from(route('admin.roles.index'))->delete(route('admin.roles.destroy', $role))
            ->assertSessionHas('admin.status', 'No se puede eliminar un rol asignado a usuarios. Cámbiales el rol primero.');
        $this->assertModelExists($role);

        $role->users()->detach();
        $this->delete(route('admin.roles.destroy', $role))->assertSessionHas('admin.status', 'Rol eliminado.');
        $this->assertModelMissing($role);
    }

    public function test_tenant_roles_are_not_admin_roles(): void
    {
        $officeRole = Role::create(['name' => 'Cajero', 'guard_name' => 'web']);

        $this->getJson(route('admin.roles.edit', $officeRole))->assertNotFound();
        $this->get(route('admin.roles.index'))->assertInertia(fn (Assert $page) => $page->has('roles', 1));
        $this->assertFalse(Permission::query()->where('guard_name', 'web')->exists());
    }
}
