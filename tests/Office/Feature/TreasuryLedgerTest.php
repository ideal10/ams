<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\Ledger\LedgerCategory;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Ledger\TransactionLine;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Treasury\Ledger\AssessmentLedgerEntries;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Services\Treasury\Ledger\TaxpayerAccountResolver;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\Ledger\TaxpayerAccountFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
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

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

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

    public function test_every_line_is_written_with_its_concepts_category(): void
    {
        $entries = array_map(fn (LedgerConcept $concept): LedgerEntry => new LedgerEntry($concept, MoneyFactory::fromDecimalString('10'), 2024), LedgerConcept::cases());

        $charge = $this->ledger->charge($this->account, $this->source, $entries);

        $this->assertSame([
            'administrative_charge' => LedgerCategory::SANCTION,
            'property' => LedgerCategory::TAX,
            'property_interest' => LedgerCategory::INTEREST,
            'fire_department' => LedgerCategory::TAX,
            'fire_department_interest' => LedgerCategory::INTEREST,
            'environmental' => LedgerCategory::TAX,
            'environmental_interest' => LedgerCategory::INTEREST,
            'street_lighting' => LedgerCategory::TAX,
            'ica' => LedgerCategory::TAX,
            'ica_interest' => LedgerCategory::INTEREST,
            'ica_sanction' => LedgerCategory::SANCTION,
            'credit_balance' => LedgerCategory::CREDIT,
        ], $charge->fresh('lines')->lines->mapWithKeys(fn (TransactionLine $line) => [$line->concept->value => $line->category])->all());
        $this->assertSame(0, TransactionLine::whereNotNull('concept_code')->orWhereNotNull('period')->count());
    }

    public function test_two_concept_codes_in_one_year_stay_separate(): void
    {
        $this->ledger->charge($this->account, $this->source, [
            $this->icaEntry('100', 'P02'),
            $this->icaEntry('40', 'P10'),
        ]);

        $this->payOutstanding('110');

        $this->assertSame([['P10', null, '30.00']], $this->outstandingIca());
    }

    public function test_concept_codes_that_differ_only_in_case_stay_separate(): void
    {
        $this->ledger->charge($this->account, $this->source, [
            $this->icaEntry('100', 'P02'),
            $this->icaEntry('40', 'p02'),
        ]);

        $this->assertSame([['P02', null, '100.00'], ['p02', null, '40.00']], $this->outstandingIca());
        $this->assertSame(1, TransactionLine::where('concept_code', 'p02')->count());

        $this->payOutstanding('110');

        $this->assertSame([['p02', null, '30.00']], $this->outstandingIca());
    }

    public function test_a_taken_consecutive_is_retried_with_a_new_number(): void
    {
        $other = Agreement::create(['consecutive' => 2, 'total_amount' => 50, 'years' => [2024], 'agreed_at' => now()]);
        $collided = false;

        Transaction::creating(function (Transaction $transaction) use (&$collided, $other): void {
            if ($collided) {
                return;
            }

            $collided = true;
            DB::table('treasury_transactions')->insert([
                ...$transaction->getAttributes(),
                'id' => (string) Str::ulid(),
                'source_id' => $other->id,
                'idempotency_key' => 'another-event',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $charge = $this->ledger->charge($this->account, $this->source, [$this->icaEntry('100', 'P02')]);

        $this->assertTrue($collided);
        $this->assertSame($this->source->id, $charge->source_id);
        $this->assertSame(2, $charge->consecutive);
        $this->assertCount(1, $charge->lines);
    }

    public function test_a_total_far_from_its_assessments_is_logged(): void
    {
        Log::spy();
        $property = PropertyFactory::new()->create();
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2023]);
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2023]);
        $assessment = Assessment::forceCreate(['fiscal_year' => 2023, 'total_value' => 100, 'total' => 100, 'record_id' => $record->id, 'statute_id' => $statute->id]);
        AssessmentDetail::forceCreate(['type' => 'property', 'value' => 100, 'net_value' => 100, 'total' => 100, 'assessment_id' => $assessment->id]);

        $entries = app(AssessmentLedgerEntries::class)->forYears(app(YearAmounts::class)->allocate([$assessment]), [$assessment], MoneyFactory::fromDecimalString('130'));

        $this->assertSame('100.00', MoneyFactory::toDecimalString($entries[0]->amount));
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context['document_total'] === '130.00' && $context['assessments_total'] === '100.00');
    }

    public function test_periods_of_one_year_stay_separate(): void
    {
        $this->ledger->charge($this->account, $this->source, [
            $this->icaEntry('100', 'P02', 2),
            $this->icaEntry('100', 'P02', 1),
        ]);

        $this->assertSame([['P02', 1, '100.00'], ['P02', 2, '100.00']], $this->outstandingIca());

        $this->payOutstanding('130');

        $this->assertSame([['P02', 2, '70.00']], $this->outstandingIca());
    }

    public function test_a_reversal_gives_each_concept_code_and_period_back(): void
    {
        $this->ledger->charge($this->account, $this->source, [
            $this->icaEntry('100', 'P02', 1),
            $this->icaEntry('40', 'P10', 1),
            $this->icaEntry('100', 'P02', 2),
        ]);
        $payment = $this->payOutstanding('150');

        $reversal = $this->ledger->reverse($payment);

        $this->assertSame(
            [['P02', 1, '100.00'], ['P10', 1, '40.00'], ['P02', 2, '10.00']],
            $reversal->fresh('lines')->lines->map(fn (TransactionLine $line) => [$line->concept_code, $line->period, MoneyFactory::toDecimalString($line->amount)])->all(),
        );
        $this->assertSame([LedgerCategory::TAX], $reversal->lines->pluck('category')->unique()->values()->all());
        $this->assertSame([['P02', 1, '100.00'], ['P10', 1, '40.00'], ['P02', 2, '100.00']], $this->outstandingIca());
    }

    public function test_assessments_charge_net_capital_and_net_interest_per_year(): void
    {
        $property = PropertyFactory::new()->create();
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2023]);
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2023]);
        $assessment = Assessment::forceCreate(['fiscal_year' => 2023, 'total_value' => 120, 'total' => 125, 'record_id' => $record->id, 'statute_id' => $statute->id]);
        AssessmentDetail::forceCreate(['type' => 'property', 'value' => 100, 'net_value' => 100, 'interest' => 30, 'interest_discount' => 10, 'total' => 120, 'assessment_id' => $assessment->id]);
        AssessmentDetail::forceCreate(['type' => 'street_lighting', 'value' => 5, 'net_value' => 5, 'total' => 5, 'assessment_id' => $assessment->id]);

        $entries = app(AssessmentLedgerEntries::class)->forYears(
            app(YearAmounts::class)->allocate([$assessment->load('details', 'record')], MoneyFactory::fromDecimalString('7')),
            [$assessment],
            MoneyFactory::fromDecimalString('133'),
        );

        $this->assertSame([
            ['', 'administrative_charge', '7.00'],
            ['2023', 'property', '100.00'],
            ['2023', 'property_interest', '20.00'],
            ['2023', 'street_lighting', '6.00'],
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

    private function icaEntry(string $amount, string $code, ?int $period = null): LedgerEntry
    {
        return new LedgerEntry(LedgerConcept::ICA, MoneyFactory::fromDecimalString($amount), 2024, conceptCode: $code, period: $period);
    }

    private function payOutstanding(string $amount): Transaction
    {
        return $this->ledger->pay(
            $this->account,
            $this->source->payments()->create(['consecutive' => 1, 'amount' => $amount]),
            MoneyFactory::fromDecimalString($amount),
            $this->ledger->outstanding($this->account->transactions()->getQuery()),
        );
    }

    /**
     * @return list<array{string|null, int|null, string}>
     */
    private function outstandingIca(): array
    {
        return array_map(
            fn (LedgerEntry $entry): array => [$entry->conceptCode, $entry->period, MoneyFactory::toDecimalString($entry->amount)],
            $this->ledger->outstanding($this->account->transactions()->getQuery()),
        );
    }
}
