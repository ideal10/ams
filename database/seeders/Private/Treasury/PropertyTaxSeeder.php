<?php

namespace Database\Seeders\Private\Treasury;

use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use App\Private\Models\Treasury\PropertyTax\Statute;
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
            InterestRateSeeder::class,
        ]);

        // Settings

        $statute = Statute::factory()->create(['applies_from_year' => now()->year - 1]);

        Concept::factory()
            ->for($statute, 'statute')
            ->has(ConceptRate::factory()->state(['value' => 5, 'divisor' => 1000, 'applies_from_year' => 2025]), 'rates')
            ->create(['type' => 'property']);

        Concept::factory()
            ->for($statute, 'statute')
            ->has(ConceptRate::factory()->state(['value' => 10, 'divisor' => 100, 'applies_from_year' => 2025]), 'rates')
            ->create(['type' => 'environmental', 'parent_concept_type' => 'property']);

        Concept::firstWhere('type', 'property')?->caps()->create(['type' => 'prev_amount_percentage', 'values' => [50]]);
    }
}
