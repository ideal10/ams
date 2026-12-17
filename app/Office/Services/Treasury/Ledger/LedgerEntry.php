<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use Money\Money;

/**
 * One amount for one concept, and for property tax the fiscal year, property
 * and record it belongs to. A tax whose concepts each municipality configures
 * (ICA) adds the concept's code, and a tax filed several times a year adds the
 * period. Describes a charge, an open (outstanding) item or an allocated
 * payment before it becomes a `TransactionLine`.
 */
final readonly class LedgerEntry
{
    /**
     * @param  int|null  $period  the filing period within the fiscal year; null for a yearly amount
     */
    public function __construct(
        public LedgerConcept $concept,
        public Money $amount,
        public ?int $fiscalYear = null,
        public ?string $propertyId = null,
        public ?string $propertyRecordId = null,
        public ?string $conceptCode = null,
        public ?int $period = null,
    ) {}

    public function withAmount(Money $amount): self
    {
        return new self($this->concept, $amount, $this->fiscalYear, $this->propertyId, $this->propertyRecordId, $this->conceptCode, $this->period);
    }

    /**
     * Identifies what the entry is owed for, regardless of its amount.
     */
    public function key(): string
    {
        return implode('|', [
            $this->fiscalYear ?? '',
            $this->concept->value,
            $this->propertyRecordId ?? '',
            $this->propertyId ?? '',
            $this->period ?? '',
            $this->conceptCode ?? '',
        ]);
    }
}
