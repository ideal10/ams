<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * A calculated return: every form line, the activities and sanctions behind
 * lines 17 and 31, and how it is booked (`components`, which add up to
 * `total` once `roundingAdjustment`, the line 38 rounding, is added).
 */
final readonly class DeclarationResult
{
    /**
     * @param  array<int, LineResult>  $lines  by line number
     * @param  list<ActivityResult>  $activities
     * @param  list<SanctionResult>  $sanctions
     * @param  list<PostingComponent>  $components
     */
    public function __construct(
        public array $lines,
        public array $activities,
        public array $sanctions,
        public array $components,
        public Money $roundingAdjustment,
        public Money $total,
    ) {}

    public function line(FormLine $line): Money
    {
        return $this->lines[$line->value]->amount ?? MoneyFactory::zero();
    }

    /**
     * Line amounts as decimal strings, by line number.
     *
     * @return array<int, string>
     */
    public function amounts(): array
    {
        return array_map(fn (LineResult $line): string => MoneyFactory::toDecimalString($line->amount), $this->lines);
    }
}
