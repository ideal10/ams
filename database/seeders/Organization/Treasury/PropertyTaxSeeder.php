<?php

namespace Database\Seeders\Private\Treasury;

use Illuminate\Database\Seeder;

class PropertyTaxSeeder extends Seeder
{
    /**
     * Seed the database.
     */
    public function run(): void
    {
        $this->call([
            PropertySeeder::class,
        ]);
    }
}
