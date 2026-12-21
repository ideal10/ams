<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * One amount of a declaration as it is booked: the form line it comes from,
 * Financiero's concept code, and its ledger concept. Charges are positive;
 * credits and discounts negative. A declaration's components add up to
 * line 40 minus the line 38 rounding. A discount or interest names the
 * concept code it was worked out on (`appliesTo`).
 */
final readonly class PostingComponent
{
    public function __construct(
        public FormLine $line,
        public ?string $financieroCode,
        public LedgerConcept $ledgerConcept,
        public Money $amount,
        public string $label,
        public ?string $appliesTo = null,
    ) {}

    /**
     * @return array{line: int, financiero_code: string|null, ledger_concept: string, amount: string, label: string, applies_to: string|null}
     */
    public function toArray(): array
    {
        return [
            'line' => $this->line->value,
            'financiero_code' => $this->financieroCode,
            'ledger_concept' => $this->ledgerConcept->value,
            'amount' => MoneyFactory::toDecimalString($this->amount),
            'label' => $this->label,
            'applies_to' => $this->appliesTo,
        ];
    }
}
