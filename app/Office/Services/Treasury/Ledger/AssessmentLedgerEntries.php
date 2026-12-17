<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Support\Facades\Log;
use Money\Money;

/**
 * Turns persisted assessments into what they charge, per fiscal year and
 * concept: each detail's net amount as its capital concept, and its interest
 * net of the interest discount as its interest concept. A document-level
 * administrative charge has no fiscal year.
 */
class AssessmentLedgerEntries
{
    /**
     * @param  iterable<Assessment>  $assessments  with `details` and `record` loaded or loadable
     * @param  Money|null  $target  what the document totals; when it differs from the
     *                              assessments by less than one currency unit per entry (the
     *                              rounding of whole-peso documents), the last entry absorbs it
     * @return list<LedgerEntry> positive amounts
     */
    public function forAssessments(iterable $assessments, ?Money $administrativeCharge = null, ?Money $target = null): array
    {
        $entries = [];

        if ($administrativeCharge !== null && $administrativeCharge->isPositive()) {
            $entries[] = new LedgerEntry(LedgerConcept::ADMINISTRATIVE_CHARGE, $administrativeCharge);
        }

        foreach (collect($assessments)->sortBy('fiscal_year') as $assessment) {
            $amounts = [];

            /** @var AssessmentDetail $detail */
            foreach ($assessment->details as $detail) {
                $capital = LedgerConcept::forDetailType($detail->type);
                $amounts[$capital->value] = ($amounts[$capital->value] ?? MoneyFactory::zero())->add($detail->net_amount);

                $interestConcept = LedgerConcept::interestForDetailType($detail->type);

                if ($interestConcept !== null) {
                    $interest = ($detail->interest ?? MoneyFactory::zero())->subtract($detail->interest_discount ?? MoneyFactory::zero());
                    $amounts[$interestConcept->value] = ($amounts[$interestConcept->value] ?? MoneyFactory::zero())->add($interest);
                }
            }

            foreach ($amounts as $concept => $amount) {
                if ($amount->isZero()) {
                    continue;
                }

                $entries[] = new LedgerEntry(
                    LedgerConcept::from($concept),
                    $amount,
                    (int) $assessment->fiscal_year,
                    $assessment->record?->property_id,
                    $assessment->record_id,
                );
            }
        }

        return $target === null ? $entries : $this->reconcile($entries, $target);
    }

    /**
     * The split of a cash receipt as Financiero reported it, each amount tied
     * to the property and record of its fiscal year.
     *
     * @param  list<array{fiscal_year: int, concept: string, amount: int|float|string}>  $allocation  `concept` as in `YearAmounts::ALLOCATABLE`
     * @param  iterable<Assessment>  $assessments  the document's, with `record` loaded or loadable
     * @return list<LedgerEntry> positive amounts
     */
    public function forAllocation(array $allocation, iterable $assessments): array
    {
        $byYear = collect($assessments)->keyBy('fiscal_year');

        return array_map(function (array $line) use ($byYear): LedgerEntry {
            $assessment = $byYear->get($line['fiscal_year']);

            return new LedgerEntry(
                LedgerConcept::from($line['concept']),
                MoneyFactory::fromDecimalString((string) $line['amount']),
                (int) $line['fiscal_year'],
                $assessment?->record?->property_id,
                $assessment?->record_id,
            );
        }, $allocation);
    }

    /**
     * @param  list<LedgerEntry>  $entries
     * @return list<LedgerEntry>
     */
    private function reconcile(array $entries, Money $target): array
    {
        if ($entries === []) {
            return $entries;
        }

        $drift = $target->subtract(ImputationAllocator::total($entries));
        $tolerance = MoneyFactory::fromDecimalString((string) count($entries));

        if ($drift->isZero()) {
            return $entries;
        }

        if ($drift->absolute()->greaterThanOrEqual($tolerance)) {
            // More than rounding: the ledger will show the difference as still owed or as a balance in favor.
            Log::warning('A document total does not match its assessments in the treasury ledger.', [
                'document_total' => MoneyFactory::toDecimalString($target),
                'assessments_total' => MoneyFactory::toDecimalString(ImputationAllocator::total($entries)),
                'assessment_record_ids' => array_values(array_unique(array_filter(array_map(fn (LedgerEntry $entry): ?string => $entry->propertyRecordId, $entries)))),
            ]);

            return $entries;
        }

        $last = array_key_last($entries);
        $entries[$last] = $entries[$last]->withAmount($entries[$last]->amount->add($drift));

        return $entries;
    }
}
