<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class TenantSeeder extends Seeder
{
    /**
     * Seed the database.
     */
    public function run(): void
    {
        $this->call([
            Organization\Treasury\PropertyTaxSeeder::class
        ]);
    }
}
