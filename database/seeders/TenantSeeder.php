<?php

namespace Database\Seeders;

use App\Private\Models\PrivateUser;
use App\Public\Models\PublicUser;
use Illuminate\Database\Seeder;

class TenantSeeder extends Seeder
{
    /**
     * Seed the database.
     */
    public function run(): void
    {
        PrivateUser::factory()->create([
            'username' => 'prueba',
            'name' => 'Funcionario de Prueba',
            'email' => 'funcionario@ams.com',
        ]);

        PublicUser::factory()->create([
            'name' => 'Contribuyente de Prueba',
            'email' => 'contribuyente@ams.com',
        ]);

        $this->call([
            Private\Treasury\PropertyTaxSeeder::class,
        ]);
    }
}
