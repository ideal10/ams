<?php

namespace Tests\Office\Unit;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Support\Money\MoneyFactory;
use Tests\TestCase;

class ImputationAllocatorTest extends TestCase
{
    private ImputationAllocator $allocator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->allocator = new ImputationAllocator;
    }

    public function test_pays_the_oldest_year_first_and_interest_before_capital(): void
    {
        $allocation = $this->allocator->allocate(MoneyFactory::fromDecimalString('250'), [
            $this->entry(LedgerConcept::PROPERTY, '100', 2024),
            $this->entry(LedgerConcept::PROPERTY_INTEREST, '50', 2024),
            $this->entry(LedgerConcept::PROPERTY, '100', 2023),
            $this->entry(LedgerConcept::FIRE_DEPARTMENT_INTEREST, '20', 2023),
        ]);

        $this->assertSame([
            ['2023', 'fire_department_interest', '20.00'],
            ['2023', 'property', '100.00'],
            ['2024', 'property_interest', '50.00'],
            ['2024', 'property', '80.00'],
        ], $this->summarize($allocation));
    }

    public function test_document_charges_without_a_year_go_before_any_year(): void
    {
        $allocation = $this->allocator->allocate(MoneyFactory::fromDecimalString('30'), [
            $this->entry(LedgerConcept::PROPERTY_INTEREST, '50', 2020),
            $this->entry(LedgerConcept::ADMINISTRATIVE_CHARGE, '10'),
        ]);

        $this->assertSame([
            ['', 'administrative_charge', '10.00'],
            ['2020', 'property_interest', '20.00'],
        ], $this->summarize($allocation));
    }

    public function test_an_exact_payment_covers_everything_and_leaves_no_balance(): void
    {
        $allocation = $this->allocator->allocate(MoneyFactory::fromDecimalString('150.50'), [
            $this->entry(LedgerConcept::PROPERTY, '100.25', 2024),
            $this->entry(LedgerConcept::STREET_LIGHTING, '50.25', 2024),
        ]);

        $this->assertSame([
            ['2024', 'property', '100.25'],
            ['2024', 'street_lighting', '50.25'],
        ], $this->summarize($allocation));
    }

    public function test_an_overpayment_leaves_a_balance_in_favor(): void
    {
        $allocation = $this->allocator->allocate(MoneyFactory::fromDecimalString('120'), [
            $this->entry(LedgerConcept::PROPERTY, '100', 2024),
        ]);

        $this->assertSame([
            ['2024', 'property', '100.00'],
            ['', 'credit_balance', '20.00'],
        ], $this->summarize($allocation));
    }

    public function test_items_already_covered_are_skipped(): void
    {
        $allocation = $this->allocator->allocate(MoneyFactory::fromDecimalString('10'), [
            $this->entry(LedgerConcept::PROPERTY_INTEREST, '0', 2023),
            $this->entry(LedgerConcept::PROPERTY, '40', 2023),
        ]);

        $this->assertSame([['2023', 'property', '10.00']], $this->summarize($allocation));
    }

    private function entry(LedgerConcept $concept, string $amount, ?int $year = null): LedgerEntry
    {
        return new LedgerEntry($concept, MoneyFactory::fromDecimalString($amount), $year);
    }

    /**
     * @param  list<LedgerEntry>  $allocation
     * @return list<array{string, string, string}>
     */
    private function summarize(array $allocation): array
    {
        return array_map(fn (LedgerEntry $entry): array => [
            (string) $entry->fiscalYear,
            $entry->concept->value,
            MoneyFactory::toDecimalString($entry->amount),
        ], $allocation);
    }
}
