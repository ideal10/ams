<?php

namespace Database\Seeders;

use App\Office\Models\OfficeUser;
use App\Counter\Models\PublicUser;
use Illuminate\Database\Seeder;

class TenantSeeder extends Seeder
{
    /**
     * Seed the database.
     */
    public function run(): void
    {
        OfficeUser::factory()->create([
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
