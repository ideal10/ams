<?php

namespace App\Private\Services\Treasury;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class PropertyTaxDueDateResolver
{
    /**
     * Compute the due date for a batch of assessments.
     *
     * Priority:
     *  1. If the batch contains prior-year debt (any fiscal year < $now->year), the debt is
     *     immediately due: base = $now.
     *  2. If an incentive discount is active on any assessment, the discount period end is the
     *     last day to pay without losing the discount: base = end of applies_to_month.
     *  3. Otherwise, interest begins at interest_start_month on the statute: base = last day
     *     of the month before interest_start_month in the fiscal year of the latest assessment.
     *
     * The statute's due_date_offset (nullable smallint) adds extra leniency days to whichever
     * base applies. The result is always the end of that day: an invoice stays payable
     * through its due date.
     *
     * @param  array<Assessment>  $assessments  All unpaid assessments for this document batch.
     */
    public function resolve(array $assessments, Statute $statute, CarbonInterface $now): CarbonInterface
    {
        $fiscalYears = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);
        $offset = (int) ($statute->due_date_offset ?? 0);

        // Prior debt: any assessment is older than the current year
        if (min($fiscalYears) < $now->year) {
            return $now->copy()->addDays($offset)->endOfDay();
        }

        // Incentive discount active: use the end of the discount application month
        $incentiveDiscount = collect($assessments)
            ->map(fn (Assessment $a) => $a->incentive_discount)
            ->filter()
            ->first();

        if ($incentiveDiscount && $incentiveDiscount->applies_to_month) {
            $discountYear = $incentiveDiscount->applies_to_year ?? $now->year;
            $base = Carbon::create($discountYear, $incentiveDiscount->applies_to_month)->endOfMonth();

            return $base->addDays($offset)->endOfDay();
        }

        // No discount: last day before interest_start_month kicks in
        $latestFiscalYear = max($fiscalYears);
        $interestMonth = (int) ($statute->interest_start_month ?? 1);
        $base = Carbon::create($latestFiscalYear, $interestMonth)->startOfMonth()->subDay();

        return $base->addDays($offset)->endOfDay();
    }
}
