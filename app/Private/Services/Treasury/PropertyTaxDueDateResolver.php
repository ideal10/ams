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
     * The result is always the end of that day in the user timezone (an invoice stays payable through
     * its due date), returned in UTC. A date already in the past becomes the end of today.
     *
     * @param  array<Assessment>  $assessments  All unpaid assessments for this document batch.
     */
    public function resolve(array $assessments, Statute $statute, CarbonInterface $now): CarbonInterface
    {
        $timezone = config('app.user_timezone');
        $today = $now->copy()->setTimezone($timezone);
        $fiscalYears = array_map(fn (Assessment $a) => $a->fiscal_year, $assessments);

        // Prior debt: any assessment is older than the current year
        if (min($fiscalYears) < $today->year) {
            return $today->endOfDay()->utc();
        }

        // Incentive discount active: use the end of the discount application month
        $incentiveDiscount = collect($assessments)
            ->map(fn (Assessment $a) => $a->incentive_discount)
            ->filter()
            ->first();

        if ($incentiveDiscount && $incentiveDiscount->applies_to_month) {
            $discountYear = $incentiveDiscount->applies_to_year ?? $today->year;
            $base = Carbon::create($discountYear, $incentiveDiscount->applies_to_month, 1, 0, 0, 0, $timezone)->endOfMonth();

            return $this->notBeforeToday($base->endOfDay(), $today);
        }

        // No discount: last day before interest_start_month kicks in
        $latestFiscalYear = max($fiscalYears);
        $interestMonth = (int) ($statute->interest_start_month ?? 1);
        $base = Carbon::create($latestFiscalYear, $interestMonth, 1, 0, 0, 0, $timezone)->subDay();

        return $this->notBeforeToday($base->endOfDay(), $today);
    }

    /**
     * A due date that has already passed means interest is accruing daily, so the document is payable
     * through today, exactly like prior-year debt. Always returned in UTC for storage.
     */
    private function notBeforeToday(CarbonInterface $dueDate, CarbonInterface $today): CarbonInterface
    {
        return ($dueDate->lt($today) ? $today->copy()->endOfDay() : $dueDate)->utc();
    }
}
