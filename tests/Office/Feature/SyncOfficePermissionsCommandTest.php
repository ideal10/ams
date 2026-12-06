<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Authorization\Role;
use Tests\TenantTestCase;

class SyncOfficePermissionsCommandTest extends TenantTestCase
{
    public function test_it_restores_the_default_roles(): void
    {
        Role::findByName(RoleName::Auditor->value, 'office')->delete();

        $this->artisan('office:sync-permissions', ['--tenants' => [$this->tenant->getTenantKey()]])
            ->expectsOutputToContain('Permission catalog synced.')
            ->assertSuccessful();

        $this->assertTrue(Role::where('name', RoleName::Auditor->value)->where('guard_name', 'office')->exists());
    }

    public function test_the_v0_1_name_still_runs_it(): void
    {
        $this->artisan('private:sync-permissions', ['--tenants' => [$this->tenant->getTenantKey()]])
            ->assertSuccessful();
    }
}
