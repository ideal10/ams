<?php

namespace Database\Seeders\Private\Treasury;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyTax\EconomicDestinationCode;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Database\Seeder;

class PropertySeeder extends Seeder
{
    /**
     * Seed the database.
     */
    public function run(): void
    {
        PropertyType::factory(3)->create();
        EconomicDestination::factory(3)
            ->hasCodes(3)
            ->create();

        Property::factory(8192)
            ->hasOwners(1, function () {
                return [
                    'fiscal_year' => now()->year,
                ];
            })
            ->hasRecords(8, function () {
                return [
                    'fiscal_year' => now()->year,
                    'property_type_id' => PropertyType::all()->random()->id,
                    'economic_destination_code_id' => EconomicDestinationCode::all()->random()->id
                ];
            })
            ->create();
    }
}
