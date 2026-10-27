<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Estatuto Tributario art. 817: the municipality's right to collect a fiscal
 * year's property tax prescribes five years after the tax became collectible.
 * Only a prescribed year can be forgiven.
 */
class PropertyTaxStatuteOfLimitations
{
    public const TERM_IN_YEARS = 5;

    /**
     * The day a fiscal year's tax became collectible (exigible), from which the
     * five-year term runs: the day its statute starts charging late interest,
     * as `PropertyTaxCalculationContextResolver::getInterestStartDate()` does,
     * or January 1 of the fiscal year when the statute sets no month.
     */
    public function collectibleSince(int $fiscalYear, ?Statute $statute): CarbonInterface
    {
        $timezone = config('app.user_timezone');
        $month = (int) ($statute?->interest_start_month ?? 1);

        return Carbon::create($fiscalYear, max(1, $month), 1, 0, 0, 0, $timezone);
    }

    public function isPrescribed(int $fiscalYear, ?Statute $statute, CarbonInterface $at): bool
    {
        return $this->collectibleSince($fiscalYear, $statute)->copy()->addYears(self::TERM_IN_YEARS)->lte($at);
    }
}
