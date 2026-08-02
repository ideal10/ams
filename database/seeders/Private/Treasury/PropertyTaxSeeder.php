<?php

namespace Database\Seeders\Private\Treasury;

use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Illuminate\Database\Eloquent\Factories\Sequence;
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

        Statute::factory()
            ->hasRates(2, new Sequence(
                ['type' => 'property', 'value' => 5, 'divisor' => 1000, 'applies_from_year' => 2025],
                ['type' => 'environmental', 'value' => 10, 'divisor' => 100, 'applies_from_year' => 2025, 'parent_rate_type' => 'property'],
            ))
            ->create(['applies_from_year' => now()->year - 1]);

        RateSetting::firstWhere('type', 'property')?->caps()->create(['type' => 'prev_amount_percentage', 'values' => [50]]);
    }
}
