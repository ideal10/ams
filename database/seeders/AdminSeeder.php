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
        AdminUser::factory()->create([
            'name' => 'Admin',
            'username' => 'admin'
        ]);

        $test_tenant = Tenant::factory()->create();
        $test_tenant->domains()->create([
            'domain' => 'test'
        ]);

        Tenant::factory(5)
            ->afterCreating(function ($tenant) {
                $tenant->createDomain(strtolower(explode(' ', $tenant->name)[0]));
            })
            ->create();
    }
}
