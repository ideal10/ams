<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\Ledger\LedgerCategory;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Models\Treasury\IcaTax\Declaration;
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
 * interest, as Financiero's cash desk nets them. The line 38 rounding goes
 * to the first tax. A declaration that leaves a balance in favor charges
 * nothing.
 */
class DeclarationCharges
{
    /**
     * @return list<LedgerEntry> positive amounts
     */
    public function entries(Declaration $declaration): array
    {
        $positives = [];
        $discounts = [];
        $credits = MoneyFactory::zero();

        foreach ($declaration->posting_components ?? [] as $component) {
            $amount = MoneyFactory::fromDecimalString($component['amount']);
            $line = FormLine::from($component['line']);
            $key = $component['ledger_concept'].'|'.($component['financiero_code'] ?? '');

            if ($line === FormLine::DISCOUNT) {
                $discounts[] = ['amount' => $amount->absolute(), 'applies_to' => $component['applies_to'] ?? null];
            } elseif ($amount->isNegative()) {
                $credits = $credits->add($amount->absolute());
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
            $target = $this->indexOfConcept($positives, $discount['applies_to']) ?? 0;
            $positives = $this->lower($positives, $discount['amount'], $target);
        }

        $positives = $this->lower($positives, $credits);

        $rounding = $declaration->rounding_adjustment;

        if (! $rounding->isZero() && $positives !== []) {
            $positives[0]['amount'] = $positives[0]['amount']->add($rounding);
        }

        return array_values(array_filter(array_map(fn (array $item): LedgerEntry => new LedgerEntry(
            $item['concept'],
            $item['amount'],
            $declaration->fiscal_year,
            conceptCode: $item['code'],
            period: $declaration->period,
        ), $positives), fn (LedgerEntry $entry): bool => $entry->amount->isPositive()));
    }

    /**
     * @param  list<array{concept: LedgerConcept, code: string|null, amount: Money, line: FormLine}>  $positives
     * @return list<array{concept: LedgerConcept, code: string|null, amount: Money, line: FormLine}>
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

        return $positives;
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
