<?php

namespace Tests\Admin\Feature;

use App\AdminNavigation;
use App\AdminPermissions;
use App\Enums\AdminRoleName;
use App\Models\AdminUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The Admin roles matrix: one permission per sidebar section and action
 * ("{section}.{action}", guard `admin`), with the sections taken from
 * `AdminNavigation`.
 */
class AdminPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sections_come_from_the_navigation_items_with_a_permission(): void
    {
        $keys = array_column(AdminPermissions::sections(), 'key');

        $this->assertSame([
            'entities', 'entity-levels',
            'services', 'clients', 'product-modules', 'interest-links', 'support-phones',
            'contact-messages', 'privacy-policy',
            'help', 'publications', 'identity-access',
            'electronic-payment-settings', 'financiero-bridge',
            'users', 'roles', 'audit-logs', 'tenant-features', 'monitoring',
        ], $keys);

        // Tenants shares the entities' row.
        $navigationKeys = array_values(array_unique(array_column(AdminNavigation::items(), 'permission')));
        $this->assertSame($navigationKeys, $keys);
    }

    public function test_sections_offer_the_four_actions_unless_they_say_otherwise(): void
    {
        $actions = array_column(AdminPermissions::sections(), 'actions', 'key');

        $this->assertSame(AdminPermissions::DEFAULT_ACTIONS, $actions['services']);
        $this->assertSame(['view', 'update', 'delete', 'notify'], $actions['contact-messages']);
        $this->assertSame(['view', 'update', 'publish'], $actions['privacy-policy']);
        $this->assertSame(['view', 'update'], $actions['identity-access']);
        $this->assertSame(['view', 'update'], $actions['financiero-bridge']);
        $this->assertSame(['view', 'create', 'update', 'delete', 'password'], $actions['users']);
        $this->assertSame(['view'], $actions['audit-logs']);
        $this->assertSame(['view'], $actions['monitoring']);
        $this->assertSame(['view', 'update'], $actions['tenant-features']);

        foreach ($actions as $sectionActions) {
            $this->assertSame([], array_diff($sectionActions, AdminPermissions::ACTIONS));
        }
    }

    public function test_all_lists_every_section_action(): void
    {
        $all = AdminPermissions::all();

        $this->assertContains('services.delete', $all);
        $this->assertContains('entities.update', $all);
        $this->assertContains('contact-messages.notify', $all);
        $this->assertContains('privacy-policy.publish', $all);
        $this->assertContains('monitoring.view', $all);
        $this->assertNotContains('audit-logs.delete', $all);
        $this->assertSame(count($all), count(array_unique($all)));
    }

    public function test_sync_is_idempotent_quiet_and_uses_the_admin_guard(): void
    {
        Activity::query()->delete();

        Artisan::call('app:sync-admin-permissions');
        Artisan::call('app:sync-admin-permissions');

        $this->assertSame(count(AdminPermissions::all()), Permission::where('guard_name', AdminRoleName::GUARD)->count());
        $this->assertSame(0, Permission::where('guard_name', '!=', AdminRoleName::GUARD)->count());
        $this->assertSame(1, Role::where('name', AdminRoleName::SuperAdmin->value)->where('guard_name', AdminRoleName::GUARD)->count());
        $this->assertSame(0, Activity::count());
    }

    public function test_sync_never_deletes_permissions(): void
    {
        Permission::create(['name' => 'retired.view', 'guard_name' => AdminRoleName::GUARD]);

        AdminPermissions::sync();

        $this->assertTrue(Permission::where('name', 'retired.view')->exists());
    }

    public function test_within_limits_what_an_actor_may_grant_to_their_own_permissions(): void
    {
        $superAdmin = AdminUser::factory()->superAdmin()->create();
        $editor = AdminUser::factory()->withPermissions('services.view', 'services.update')->create();

        $this->assertTrue(AdminPermissions::within($superAdmin, ['users.delete', 'roles.update']));
        $this->assertTrue(AdminPermissions::within($editor, ['services.view']));
        $this->assertTrue(AdminPermissions::within($editor, []));
        $this->assertFalse(AdminPermissions::within($editor, ['services.view', 'services.delete']));
    }

    public function test_describe_names_the_granted_actions_per_section(): void
    {
        $this->assertSame(
            'Servicios: ver, editar · Clientes: ver',
            AdminPermissions::describe(['clients.view', 'services.update', 'services.view']),
        );
        $this->assertNull(AdminPermissions::describe([]));
    }

    public function test_navigation_only_shows_what_the_user_may_open(): void
    {
        $editor = AdminUser::factory()->withPermissions('services.view', 'contact-messages.view')->create();

        $groups = AdminNavigation::groupsFor($editor);

        $this->assertSame(['Contenido', 'Contacto'], array_column($groups, 'label'));
        $this->assertSame(['Servicios'], array_column($groups[0]['items'], 'label'));
        $this->assertSame([], AdminNavigation::groupsFor(null));
        $this->assertCount(count(AdminNavigation::groups()), AdminNavigation::groupsFor(AdminUser::factory()->superAdmin()->create()));
    }

    public function test_navigation_builds_without_routes_and_resolves_hrefs_lazily(): void
    {
        $services = collect(AdminNavigation::items())->firstWhere('permission', 'services');
        $entities = collect(AdminNavigation::items())->firstWhere('permission', 'entities');

        $this->assertNull(AdminNavigation::href(['index' => 'admin.not-built-yet.index']));
        $this->assertSame('admin.services.index', $services['index']);
        $this->assertStringEndsWith('/admin/directorio-entidades', AdminNavigation::href($entities));
    }
}
