<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use Money\Money;

/**
 * One amount for one concept, and for property tax the fiscal year, property
 * and record it belongs to. Describes a charge, an open (outstanding) item or
 * an allocated payment before it becomes a `TransactionLine`.
 */
final readonly class LedgerEntry
{
    public function __construct(
        public LedgerConcept $concept,
        public Money $amount,
        public ?int $fiscalYear = null,
        public ?string $propertyId = null,
        public ?string $propertyRecordId = null,
    ) {}

    public function withAmount(Money $amount): self
    {
        return new self($this->concept, $amount, $this->fiscalYear, $this->propertyId, $this->propertyRecordId);
    }

    /**
     * Identifies what the entry is owed for, regardless of its amount.
     */
    public function key(): string
    {
        return implode('|', [$this->fiscalYear ?? '', $this->concept->value, $this->propertyRecordId ?? '', $this->propertyId ?? '']);
    }
}
