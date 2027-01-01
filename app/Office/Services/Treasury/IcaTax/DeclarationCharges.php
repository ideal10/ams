<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\Ledger\LedgerCategory;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * What a filed declaration charges the taxpayer's ledger account: its
 * posting components netted down to what is owed, per concept code.
 *
 * A discount lowers the concept it was given on. Credits (exemption,
 * withholdings, self-withholdings, prior advance, prior balance in favor)
 * lower the taxes first, line 20 before the others, then sanctions, then
 * interest, as Financiero's cash desk nets them. What they leave over is the
 * balance in favor, which charges nothing. The line 38 rounding lowers as a
 * credit does, or raises the first of what is still owed. The voluntary
 * payment (line 39) is always owed in full.
 */
class DeclarationCharges
{
    /**
     * @return list<LedgerEntry> positive amounts; they add up to line 40 when the declaration does (`assertAddUp()`)
     */
    public function entries(Declaration $declaration): array
    {
        $positives = [];
        $voluntary = [];
        $discounts = [];
        $credits = $declaration->favor_balance->negative();

        foreach ($declaration->posting_components ?? [] as $component) {
            $amount = MoneyFactory::fromDecimalString($component['amount']);
            $line = FormLine::from($component['line']);
            $key = $component['ledger_concept'].'|'.($component['financiero_code'] ?? '');

            if ($line === FormLine::DISCOUNT) {
                $discounts[] = ['amount' => $amount->absolute(), 'applies_to' => $component['applies_to'] ?? null];
            } elseif ($amount->isNegative()) {
                $credits = $credits->add($amount->absolute());
            } elseif ($line === FormLine::VOLUNTARY_PAYMENT) {
                $voluntary[] = ['concept' => LedgerConcept::from($component['ledger_concept']), 'code' => $component['financiero_code'], 'amount' => $amount, 'line' => $line];
            } else {
                $positives[$key] = [
                    'concept' => LedgerConcept::from($component['ledger_concept']),
                    'code' => $component['financiero_code'],
                    'amount' => ($positives[$key]['amount'] ?? MoneyFactory::zero())->add($amount),
                    'line' => $line,
                ];
            }
        }

        $positives = array_values($positives);
        usort($positives, fn (array $a, array $b): int => [$this->nettingOrder($a['concept']), $a['line']->value] <=> [$this->nettingOrder($b['concept']), $b['line']->value]);

        // A discount lowers the concept it was given on, or the first tax.
        foreach ($discounts as $discount) {
            [$positives, $left] = $this->lower($positives, $discount['amount'], $this->indexOfConcept($positives, $discount['applies_to']) ?? 0);
            $credits = $credits->add($left);
        }

        $rounding = $declaration->rounding_adjustment;
        [$positives, $left] = $this->lower($positives, $rounding->isNegative() ? $credits->subtract($rounding) : $credits);

        // Discounts above what is owed are rounded up to zero: that part of the rounding charges nothing.
        $raise = $rounding->subtract($left);

        if ($raise->isPositive()) {
            $index = array_find_key($positives, fn (array $item): bool => $item['amount']->isPositive());

            if ($index === null) {
                $positives[] = ['concept' => LedgerConcept::ICA, 'code' => FormLine::VOLUNTARY_PAYMENT->defaultFinancieroCode(), 'amount' => $raise, 'line' => FormLine::TOTAL_TO_PAY];
            } else {
                $positives[$index]['amount'] = $positives[$index]['amount']->add($raise);
            }
        }

        return array_values(array_filter(array_map(fn (array $item): LedgerEntry => new LedgerEntry(
            $item['concept'],
            $item['amount'],
            $declaration->fiscal_year,
            conceptCode: $item['code'],
            period: $declaration->period,
        ), [...$positives, ...$voluntary]), fn (LedgerEntry $entry): bool => $entry->amount->isPositive()));
    }

    /**
     * That what the declaration charges is its line 40, and that what it books
     * is line 40 less its balance in favor, as Financiero checks too. A line
     * typed by hand whose concept is not set up is in the total and in neither.
     *
     * @throws IcaTaxRefused
     */
    public function assertAddUp(Declaration $declaration): void
    {
        $total = $declaration->total_payable;
        $charged = ImputationAllocator::total($this->entries($declaration));
        $booked = array_reduce(
            $declaration->posting_components ?? [],
            fn (Money $sum, array $component): Money => $sum->add(MoneyFactory::fromDecimalString($component['amount'])),
            $declaration->rounding_adjustment->add($declaration->favor_balance),
        );

        foreach ([$booked, $charged] as $sum) {
            if (! $sum->equals($total)) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.does_not_add_up', [
                    'sum' => MoneyFactory::toWholeUnitDecimalString($sum),
                    'total' => MoneyFactory::toWholeUnitDecimalString($total),
                ]);
            }
        }
    }

    /**
     * Takes the amount from the items in turn, from the given one on and around.
     *
     * @param  list<array{concept: LedgerConcept, code: string|null, amount: Money, line: FormLine}>  $positives
     * @return array{list<array{concept: LedgerConcept, code: string|null, amount: Money, line: FormLine}>, Money} the items, and what none was left to take from
     */
    private function lower(array $positives, Money $amount, int $from = 0): array
    {
        $order = [...range($from, count($positives) - 1), ...($from > 0 ? range(0, $from - 1) : [])];

        foreach ($positives === [] ? [] : $order as $index) {
            if (! $amount->isPositive()) {
                break;
            }

            $taken = Money::min($positives[$index]['amount'], $amount);
            $positives[$index]['amount'] = $positives[$index]['amount']->subtract($taken);
            $amount = $amount->subtract($taken);
        }

        return [$positives, $amount->isPositive() ? $amount : MoneyFactory::zero()];
    }

    /**
     * @param  list<array{concept: LedgerConcept, code: string|null, amount: Money, line: FormLine}>  $positives
     */
    private function indexOfConcept(array $positives, ?string $financieroCode): ?int
    {
        foreach ($positives as $index => $item) {
            if ($financieroCode !== null && in_array($item['line'], FormLine::conceptLines(), true) && $item['code'] === $financieroCode) {
                return $index;
            }
        }

        return null;
    }

    private function nettingOrder(LedgerConcept $concept): int
    {
        return match ($concept->category()) {
            LedgerCategory::TAX => 0,
            LedgerCategory::SANCTION => 1,
            default => 2,
        };
    }
}
