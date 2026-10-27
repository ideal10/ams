<?php

namespace Tests\Private\Feature\Concerns;

use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;

/**
 * A property with a 2026 record and the statute, rate and interest settings
 * needed for the tax calculation to produce one assessment.
 */
trait MakesBillableProperty
{
    protected function makeBillableProperty2026(): Property
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        return $property;
    }

    /**
     * A property with one record per given fiscal year, all billable under a
     * single statute that applies from the earliest year.
     *
     * @param  array<int>  $years
     */
    protected function makeBillablePropertyForYears(array $years): Property
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => max($years)])
            ->create();

        foreach ($years as $year) {
            PropertyRecordFactory::new()->create([
                'property_id' => $property->id,
                'fiscal_year' => $year,
                'appraisal_value' => 10000,
            ]);
        }

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => min($years)]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => max($years), 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        return $property;
    }
}
