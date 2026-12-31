<?php

namespace Tests\Office\Feature\Concerns;

/**
 * The amounts per fiscal year of a document made by hand, for tests that need
 * one whose voucher can be sent and do not care what it charges.
 */
trait MakesYearAmounts
{
    /**
     * @param  int  $total  all of it property tax
     * @return list<array<string, int|string|null>> as a document's `year_amounts`
     */
    protected function yearAmounts(int $total, int $year = 2024): array
    {
        $zeros = array_fill_keys([
            'property_interest', 'property_interest_discount', 'incentive_discount',
            'fire_department', 'fire_department_interest', 'fire_department_interest_discount',
            'environmental', 'environmental_interest', 'environmental_interest_discount',
            'street_lighting', 'administrative_charge',
        ], '0');

        return [[
            ...$zeros,
            'fiscal_year' => $year,
            'appraisal' => '1000000',
            'rate_per_mille' => '5',
            'gross_property' => (string) $total,
            'property' => (string) $total,
            'total' => (string) $total,
        ]];
    }
}
