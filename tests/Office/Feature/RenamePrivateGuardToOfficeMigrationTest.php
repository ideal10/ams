<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Authorization\Role;
use App\Office\Models\OfficeUser;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TenantTestCase;

class RenamePrivateGuardToOfficeMigrationTest extends TenantTestCase
{
    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_12_06_061846_rename_private_guard_to_office.php');
    }

    private function guards(string $table): array
    {
        return DB::table($table)->distinct()->pluck('guard_name')->all();
    }

    public function test_roles_and_permissions_use_the_office_guard(): void
    {
        $this->assertSame(['office'], $this->guards('roles'));
        $this->assertSame(['office'], $this->guards('permissions'));
    }

    public function test_up_moves_legacy_guard_rows_and_keeps_role_assignments(): void
    {
        $user = OfficeUser::factory()->withRole(RoleName::Auditor)->create();
        $migration = $this->migration();

        $migration->down();
        $this->assertSame(['private'], $this->guards('roles'));
        $this->assertSame(['private'], $this->guards('permissions'));

        $migration->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertSame(['office'], $this->guards('roles'));
        $this->assertSame(['office'], $this->guards('permissions'));
        $this->assertTrue($user->fresh()->hasRole(Role::findByName(RoleName::Auditor->value, 'office')));
    }
}
