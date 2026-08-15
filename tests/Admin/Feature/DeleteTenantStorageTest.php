<?php

namespace Tests\Admin\Feature;

use Illuminate\Support\Facades\File;
use Tests\TenantTestCase;

class DeleteTenantStorageTest extends TenantTestCase
{
    public function test_deleting_a_tenant_removes_its_storage_directory(): void
    {
        $tenantStoragePath = storage_path();
        File::ensureDirectoryExists(storage_path('logs'));
        File::put(storage_path('logs/marker.txt'), 'marker');

        $this->assertDirectoryExists($tenantStoragePath);

        tenancy()->end();
        $this->tenant->delete();

        $this->assertDirectoryDoesNotExist($tenantStoragePath);
    }
}
