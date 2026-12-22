<?php

namespace Database\Seeders;

use App\Admin\Models\AdminUser;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Seed the central database with the admin user. Tenants are created on
     * purpose (`php artisan tenants:create <slug>`, or the dev setup wizard).
     */
    public function run(): void
    {
        if (! AdminUser::query()->where('username', 'admin')->exists()) {
            AdminUser::factory()->create([
                'name' => 'Admin',
                'username' => 'admin',
            ]);
        }
    }
}
