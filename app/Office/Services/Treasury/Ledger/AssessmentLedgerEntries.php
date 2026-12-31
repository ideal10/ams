<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Support\Facades\Log;
use Money\Money;

/**
 * Turns a document's amounts into what it charges, per fiscal year and
 * concept: each net value as its capital concept, and its interest net of the
 * interest discount as its interest concept. The administrative charge is the
 * document's, so it has no fiscal year.
 */
class AssessmentLedgerEntries
{
    /**
     * @param  list<array<string, int|string|null>>  $yearAmounts  the document's `printedYearAmounts()`
     * @param  iterable<Assessment>  $assessments  the document's, with `record` loaded or loadable
     * @param  Money  $target  what the document totals, in whole pesos. Only one from before
     *                         documents kept their amounts can differ from them; when it is by
     *                         less than one currency unit per entry, the last entry absorbs it
     * @return list<LedgerEntry> positive amounts
     */
    public function forYears(array $yearAmounts, iterable $assessments, Money $target): array
    {
        $byYear = collect($assessments)->keyBy('fiscal_year');
        $charge = array_sum(array_map(intval(...), array_column($yearAmounts, 'administrative_charge')));
        $entries = $charge === 0 ? [] : [new LedgerEntry(LedgerConcept::ADMINISTRATIVE_CHARGE, MoneyFactory::fromDecimalString((string) $charge))];

        foreach ($yearAmounts as $year) {
            $assessment = $byYear->get($year['fiscal_year']);

            foreach (YearAmounts::componentsOf($year) as $component => $pesos) {
                if ($pesos === 0 || $component === LedgerConcept::ADMINISTRATIVE_CHARGE->value) {
                    continue;
                }

                $entries[] = new LedgerEntry(
                    LedgerConcept::from($component),
                    MoneyFactory::fromDecimalString((string) $pesos),
                    (int) $year['fiscal_year'],
                    $assessment?->record?->property_id,
                    $assessment?->record_id,
                );
            }
        }

        return $this->reconcile($entries, $target);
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
