<?php

namespace Database\Seeders;

use App\Enums\AdminRoleName;
use App\Models\AdminUser;
use App\Support\AdminPermissions;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Seed the central database with the admin permissions and the super-admin
     * user. Tenants are created on purpose (`php artisan tenants:create <slug>`,
     * or the dev setup wizard).
     */
    public function run(): void
    {
        AdminPermissions::sync();

        $admin = AdminUser::query()->firstWhere('username', 'admin') ?? AdminUser::factory()->create([
            'name' => 'Admin',
            'username' => 'admin',
            'email' => 'admin@example.com',
        ]);

        if (! $admin->isSuperAdmin()) {
            $admin->assignRole(AdminRoleName::SuperAdmin->value);
        }
    }
}
