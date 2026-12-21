<?php

namespace Tests\Office\Unit;

use App\Office\Enums\Treasury\Ledger\LedgerCategory;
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

    public function test_sanctions_go_before_interest_and_interest_before_the_tax(): void
    {
        $allocation = $this->allocator->allocate(MoneyFactory::fromDecimalString('100'), [
            $this->entry(LedgerConcept::ICA, '60', 2024),
            $this->entry(LedgerConcept::ICA_INTEREST, '30', 2024),
            $this->entry(LedgerConcept::ADMINISTRATIVE_CHARGE, '20', 2024),
        ]);

        $this->assertSame([
            ['2024', 'administrative_charge', '20.00'],
            ['2024', 'ica_interest', '30.00'],
            ['2024', 'ica', '50.00'],
        ], $this->summarize($allocation));
        $this->assertSame(
            [LedgerCategory::SANCTION, LedgerCategory::INTEREST, LedgerCategory::TAX],
            array_map(fn (LedgerEntry $entry): LedgerCategory => $entry->concept->category(), $allocation),
        );
    }

    /**
     * The order every concept had before lines carried a category: property tax
     * payments must keep being split exactly the same way.
     */
    public function test_every_concept_keeps_its_place_within_a_year(): void
    {
        $items = array_map(fn (LedgerConcept $concept): LedgerEntry => $this->entry($concept, '1', 2024), LedgerConcept::cases());

        $this->assertSame([
            'administrative_charge',
            'ica_sanction',
            'property_interest',
            'fire_department_interest',
            'environmental_interest',
            'ica_interest',
            'property',
            'fire_department',
            'environmental',
            'street_lighting',
            'ica',
            'credit_balance',
        ], array_map(fn (LedgerEntry $entry): string => $entry->concept->value, $this->allocator->inImputationOrder(array_reverse($items))));
    }

    public function test_items_of_the_same_concept_and_year_keep_the_order_they_came_in(): void
    {
        $allocation = $this->allocator->allocate(MoneyFactory::fromDecimalString('15'), [
            new LedgerEntry(LedgerConcept::PROPERTY, MoneyFactory::fromDecimalString('10'), 2024, 'property-b', 'record-b'),
            new LedgerEntry(LedgerConcept::PROPERTY, MoneyFactory::fromDecimalString('10'), 2024, 'property-a', 'record-a'),
        ]);

        $this->assertSame(['record-b', 'record-a'], array_map(fn (LedgerEntry $entry): ?string => $entry->propertyRecordId, $allocation));
    }

    public function test_a_configured_concepts_periods_are_paid_oldest_first_and_keep_their_code(): void
    {
        $allocation = $this->allocator->allocate(MoneyFactory::fromDecimalString('45'), [
            $this->entry(LedgerConcept::ICA, '10', 2024, 'P02', 2),
            $this->entry(LedgerConcept::ICA, '10', 2024, 'P10', 1),
            $this->entry(LedgerConcept::ICA, '10', 2024, 'P02', 1),
            $this->entry(LedgerConcept::ICA_INTEREST, '10', 2024, 'P20', 2),
            $this->entry(LedgerConcept::ICA, '10', 2023, 'P10', 6),
        ]);

        $this->assertSame([
            [2023, 'ica', 'P10', 6, '10.00'],
            [2024, 'ica_interest', 'P20', 2, '10.00'],
            [2024, 'ica', 'P02', 1, '10.00'],
            [2024, 'ica', 'P10', 1, '10.00'],
            [2024, 'ica', 'P02', 2, '5.00'],
        ], array_map(fn (LedgerEntry $entry): array => [
            $entry->fiscalYear, $entry->concept->value, $entry->conceptCode, $entry->period, MoneyFactory::toDecimalString($entry->amount),
        ], $allocation));
    }

    public function test_the_key_tells_concept_codes_and_periods_apart_but_not_amounts(): void
    {
        $keys = array_map(fn (LedgerEntry $entry): string => $entry->key(), [
            $this->entry(LedgerConcept::ICA, '10', 2024),
            $this->entry(LedgerConcept::ICA, '10', 2024, 'P10'),
            $this->entry(LedgerConcept::ICA, '10', 2024, 'P02'),
            $this->entry(LedgerConcept::ICA, '10', 2024, 'P02', 1),
            $this->entry(LedgerConcept::ICA, '10', 2024, 'P02', 2),
        ]);

        $this->assertCount(5, array_unique($keys));
        $this->assertSame($keys[4], $this->entry(LedgerConcept::ICA, '99', 2024, 'P02', 2)->key());
    }

    private function entry(LedgerConcept $concept, string $amount, ?int $year = null, ?string $code = null, ?int $period = null): LedgerEntry
    {
        return new LedgerEntry($concept, MoneyFactory::fromDecimalString($amount), $year, conceptCode: $code, period: $period);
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
