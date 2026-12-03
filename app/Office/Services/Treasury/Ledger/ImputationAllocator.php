<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * Splits a payment over what is owed following Estatuto Tributario art. 804:
 * the oldest fiscal year first (document-level charges, with no fiscal year,
 * before any year), and within a year charges, then interest, then the tax
 * itself (`LedgerConcept::imputationOrder()`). Whatever is left once every
 * item is covered is a balance in favor (`CREDIT_BALANCE`).
 *
 * Pure: it neither reads nor writes the database.
 */
class ImputationAllocator
{
    /**
     * @param  list<LedgerEntry>  $openItems  what is owed, as positive amounts
     * @return list<LedgerEntry> what the payment covers, as positive amounts, in imputation order
     */
    public function allocate(Money $amount, array $openItems): array
    {
        $remaining = $amount;
        $allocation = [];

        foreach ($this->inImputationOrder($openItems) as $item) {
            if (! $remaining->isPositive()) {
                break;
            }

            if (! $item->amount->isPositive()) {
                continue;
            }

            $covered = Money::min($remaining, $item->amount);
            $allocation[] = $item->withAmount($covered);
            $remaining = $remaining->subtract($covered);
        }

        if ($remaining->isPositive()) {
            $allocation[] = new LedgerEntry(LedgerConcept::CREDIT_BALANCE, $remaining);
        }

        return $allocation;
    }

    /**
     * @param  list<LedgerEntry>  $items
     * @return list<LedgerEntry>
     */
    public function inImputationOrder(array $items): array
    {
        usort($items, fn (LedgerEntry $a, LedgerEntry $b): int => [$a->fiscalYear ?? PHP_INT_MIN, $a->concept->imputationOrder()]
            <=> [$b->fiscalYear ?? PHP_INT_MIN, $b->concept->imputationOrder()]);

        return $items;
    }

    /**
     * The sum of the entries' amounts.
     *
     * @param  iterable<LedgerEntry>  $entries
     */
    public static function total(iterable $entries): Money
    {
        $total = MoneyFactory::zero();

        foreach ($entries as $entry) {
            $total = $total->add($entry->amount);
        }

        return $total;
    }
}
