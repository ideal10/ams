<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\Ledger\AssessmentLedgerEntries;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Services\Treasury\Ledger\TaxpayerAccountResolver;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\Ledger\TaxpayerAccountFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use InvalidArgumentException;
use Tests\TenantTestCase;

class TreasuryLedgerTest extends TenantTestCase
{
    private TreasuryLedger $ledger;

    private TaxpayerAccount $account;

    private Agreement $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ledger = app(TreasuryLedger::class);
        $this->account = TaxpayerAccountFactory::new()->create();
        $this->source = Agreement::create(['consecutive' => 1, 'total_amount' => 150, 'years' => [2024], 'agreed_at' => now()]);
    }

    public function test_charges_and_payments_make_up_the_account_balance(): void
    {
        $this->ledger->charge($this->account, $this->source, [
            new LedgerEntry(LedgerConcept::PROPERTY, MoneyFactory::fromDecimalString('100'), 2024),
            new LedgerEntry(LedgerConcept::PROPERTY_INTEREST, MoneyFactory::fromDecimalString('50'), 2024),
        ]);

        $this->assertSame('150.00', MoneyFactory::toDecimalString($this->account->balance()));

        $payment = $this->ledger->pay(
            $this->account,
            $this->source->payments()->create(['consecutive' => 1, 'amount' => 70]),
            MoneyFactory::fromDecimalString('70'),
            $this->ledger->outstanding($this->ledger->ofSource($this->source)),
        );

        $this->assertSame(TransactionKind::PAYMENT, $payment->kind);
        $this->assertSame(
            [['property_interest', '-50.00'], ['property', '-20.00']],
            $payment->lines->map(fn ($line) => [$line->concept->value, MoneyFactory::toDecimalString($line->amount)])->all(),
        );
        $this->assertSame('80.00', MoneyFactory::toDecimalString($this->account->balance()));
    }

    public function test_an_overpayment_leaves_the_account_in_favor(): void
    {
        $this->ledger->charge($this->account, $this->source, [new LedgerEntry(LedgerConcept::PROPERTY, MoneyFactory::fromDecimalString('100'), 2024)]);
        $this->ledger->pay(
            $this->account,
            $this->source->payments()->create(['consecutive' => 1, 'amount' => 130]),
            MoneyFactory::fromDecimalString('130'),
            $this->ledger->outstanding($this->ledger->ofSource($this->source)),
        );

        $this->assertSame('-30.00', MoneyFactory::toDecimalString($this->account->balance()));
    }

    public function test_recording_the_same_event_twice_is_a_no_op(): void
    {
        $entries = [new LedgerEntry(LedgerConcept::PROPERTY, MoneyFactory::fromDecimalString('100'), 2024)];

        $first = $this->ledger->charge($this->account, $this->source, $entries);
        $second = $this->ledger->charge($this->account, $this->source, $entries);

        $this->assertTrue($first->is($second));
        $this->assertSame(1, Transaction::count());
    }

    public function test_a_reversal_negates_the_lines_and_lets_the_event_be_recorded_again(): void
    {
        $entries = [new LedgerEntry(LedgerConcept::PROPERTY, MoneyFactory::fromDecimalString('100'), 2024)];
        $charge = $this->ledger->charge($this->account, $this->source, $entries);

        $reversal = $this->ledger->reverse($charge);

        $this->assertSame(TransactionKind::REVERSAL, $reversal->kind);
        $this->assertTrue($reversal->reverses->is($charge));
        $this->assertSame('-100.00', MoneyFactory::toDecimalString($reversal->lines->first()->amount));
        $this->assertSame('0.00', MoneyFactory::toDecimalString($this->account->balance()));
        $this->assertTrue($this->ledger->reverse($charge)->is($reversal));
        $this->assertNull($this->ledger->latestStanding($this->source, TransactionKind::CHARGE));

        $again = $this->ledger->charge($this->account, $this->source, $entries);

        $this->assertFalse($again->is($charge));
        $this->assertSame('100.00', MoneyFactory::toDecimalString($this->account->balance()));
    }

    public function test_a_reversal_cannot_be_reversed(): void
    {
        $charge = $this->ledger->charge($this->account, $this->source, [new LedgerEntry(LedgerConcept::PROPERTY, MoneyFactory::fromDecimalString('100'), 2024)]);

        $this->expectException(InvalidArgumentException::class);

        $this->ledger->reverse($this->ledger->reverse($charge));
    }

    public function test_assessments_charge_net_capital_and_net_interest_per_year(): void
    {
        $property = PropertyFactory::new()->create();
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2023]);
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2023]);
        $assessment = Assessment::forceCreate(['fiscal_year' => 2023, 'total_value' => 120, 'total' => 125, 'record_id' => $record->id, 'statute_id' => $statute->id]);
        AssessmentDetail::forceCreate(['type' => 'property', 'value' => 100, 'net_value' => 100, 'interest' => 30, 'interest_discount' => 10, 'total' => 120, 'assessment_id' => $assessment->id]);
        AssessmentDetail::forceCreate(['type' => 'street_lighting', 'value' => 5, 'net_value' => 5, 'total' => 5, 'assessment_id' => $assessment->id]);

        $entries = app(AssessmentLedgerEntries::class)->forAssessments(
            [$assessment->load('details', 'record')],
            MoneyFactory::fromDecimalString('7'),
            MoneyFactory::fromDecimalString('132.40'),
        );

        $this->assertSame([
            ['', 'administrative_charge', '7.00'],
            ['2023', 'property', '100.00'],
            ['2023', 'property_interest', '20.00'],
            ['2023', 'street_lighting', '5.40'],
        ], array_map(fn (LedgerEntry $entry) => [(string) $entry->fiscalYear, $entry->concept->value, MoneyFactory::toDecimalString($entry->amount)], $entries));
        $this->assertSame($record->id, $entries[1]->propertyRecordId);
        $this->assertSame($property->id, $entries[1]->propertyId);
    }

    public function test_accounts_are_opened_once_per_taxpayer_and_tax(): void
    {
        $property = PropertyFactory::new()->create(['cadastral_code' => '00-11']);
        PropertyOwnerFactory::new()->create(['property_id' => $property->id, 'fiscal_year' => 2024, 'is_main' => true, 'identification_number' => '123', 'name' => 'Ana Núñez']);
        $resolver = app(TaxpayerAccountResolver::class);

        $account = $resolver->forProperty($property, 2024);

        $this->assertSame('123', $account->taxpayer_identification);
        $this->assertSame(TaxType::PROPERTY_TAX, $account->tax_type);
        $this->assertTrue($account->is($resolver->forIdentification('123', TaxType::PROPERTY_TAX)));
        $this->assertFalse($account->is($resolver->forIdentification('123', TaxType::ICA)));
        $this->assertSame('predio:00-12', $resolver->forProperty(PropertyFactory::new()->create(['cadastral_code' => '00-12']), 2024)->taxpayer_identification);
    }
}
