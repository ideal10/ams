<?php

namespace Database\Seeders\Private\Treasury;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;

class PropertySeeder extends Seeder
{
    /**
     * Seed the database.
     */
    public function run(): void
    {
        $propertyType = PropertyType::factory()->create();
        $economicDestination = EconomicDestination::factory()->create();

        Property::factory(10)
            ->hasOwners(2, new Sequence(fn (Sequence $s) => ['fiscal_year' => now()->year - (1 - $s->index)]))
            ->hasRecords(2, new Sequence(fn (Sequence $s) => [
                'appraisal_value' => 100_000_000 * ($s->index + 1),
                'fiscal_year' => now()->year - (1 - $s->index),
                'property_type_id' => $propertyType->id,
                'economic_destination_id' => $economicDestination->id
            ]))
            ->create();
    }
}
