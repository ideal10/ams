<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Admin\Models\AdminUser;
use App\Models\Tenant;

class AdminSeeder extends Seeder
{
    /**
     * Seed the database.
     */
    public function run(): void
    {
        if (! AdminUser::query()->where('username', 'admin')->exists()) {
            AdminUser::factory()->create([
                'name' => 'Admin',
                'username' => 'admin'
            ]);
        }

        if (! Tenant::query()->where('name', 'Municipio de Demostración')->exists()) {
            $test_tenant = Tenant::factory()->create([
                'name' => 'Municipio de Demostración',
                'entity' => 'Secretaria de Hacienda',
                'department' => 'Departamento del Meta',
            ]);
            $test_tenant->domains()->create([
                'domain' => 'demo'
            ]);
        }
    }
}
