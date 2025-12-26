<?php

namespace Database\Seeders\Organization\Treasury;

use App\Organization\Models\Treasury\Property;
use App\Organization\Models\Treasury\Settings\PropertyTaxEconomicDestination;
use App\Organization\Models\Treasury\Settings\PropertyTaxEconomicDestinationCode;
use App\Organization\Models\Treasury\Settings\PropertyType;
use Illuminate\Database\Seeder;

class PropertySeeder extends Seeder
{
    /**
     * Seed the database.
     */
    public function run(): void
    {
        PropertyType::factory(3)->create();
        PropertyTaxEconomicDestination::factory(3)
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
                    'economic_destination_code_id' => PropertyTaxEconomicDestinationCode::all()->random()->id
                ];
            })
            ->create();
    }
}
