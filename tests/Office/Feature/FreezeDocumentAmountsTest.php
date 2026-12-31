<?php

namespace Tests\Office\Feature;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Financiero\Treasury\FinancieroAgreementPaymentVoucher;
use App\Office\Services\Treasury\DocumentAmountsFreezer;
use App\Office\Services\Treasury\Ledger\AgreementLedger;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Services\Treasury\Ledger\TaxpayerAccountResolver;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Support\Facades\Queue;
use Money\Money;
use Spatie\Activitylog\Models\Activity;
use Tests\Office\Feature\Concerns\GeneratesAssessments;
use Tests\TenantTestCase;

class FreezeDocumentAmountsTest extends TenantTestCase
{
    use GeneratesAssessments;

    private const AGREEMENTS = 40;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_unpaid_documents_keep_their_printed_total_and_get_their_amounts_per_year(): void
    {
        foreach ([Invoice::class, AuthorizedInvoice::class, PersuasiveInvoice::class] as $index => $model) {
            $document = $this->oldInvoice($model, $index + 1, ['100.20', '50.30'], charge: '3.10');

            $this->freeze();

            $document->refresh();
            $this->assertSame(['154.00', '3.00'], [MoneyFactory::toDecimalString($document->amount), MoneyFactory::toDecimalString($document->administrative_charge)], $model);
            $this->assertSame(['100', '54'], array_column($document->year_amounts, 'total'), $model);
            $this->assertSame('the printed one', $document->barcode_string, $model);
        }

        // Only the invoices Financiero has a copy of are sent again.
        $this->assertSame(['1', '2'], FinancieroPosting::where('operation', FinancieroPostingOperation::SYNC)->orderBy('document_number')->pluck('document_number')->map(strval(...))->all());
    }

    public function test_it_can_be_repeated_and_leaves_one_audit_entry_when_it_did_something(): void
    {
        $document = $this->oldInvoice(Invoice::class, 1, ['100.20']);

        $this->freeze();
        $rows = $document->refresh()->year_amounts;
        $this->freeze();

        $this->assertSame($rows, $document->refresh()->year_amounts);
        $this->assertSame(1, FinancieroPosting::count());
        $entry = Activity::where('event', 'frozen')->sole();
        $this->assertSame(1, $entry->getProperty('frozen')[$document->getMorphClass()]);
        $this->assertSame(0, $entry->getProperty('left_alone_count'));
    }

    public function test_a_dry_run_lists_and_changes_nothing(): void
    {
        $document = $this->oldInvoice(Invoice::class, 1, ['100.20']);
        $wrong = $this->oldInvoice(Invoice::class, 2, ['100.20'], amount: '150.00');

        $this->artisan('treasury:freeze-document-amounts', ['--tenant' => $this->tenant->id, '--dry-run' => true])
            ->expectsOutputToContain('would be frozen')
            ->expectsOutputToContain('1 left alone')
            ->assertExitCode(0);
        tenancy()->initialize($this->tenant);

        $this->assertSame('100.20', MoneyFactory::toDecimalString($document->refresh()->amount));
        $this->assertNull($document->year_amounts);
        $this->assertNull($wrong->refresh()->year_amounts);
        $this->assertSame([0, 0], [FinancieroPosting::count(), Activity::where('event', 'frozen')->count()]);
    }

    public function test_paid_and_annulled_documents_are_not_touched(): void
    {
        $paid = $this->oldInvoice(Invoice::class, 1, ['100.20'], ['paid_at' => now()]);
        $annulled = $this->oldInvoice(Invoice::class, 2, ['100.20'], ['annulled_at' => now()]);

        $this->freeze();

        foreach ([$paid, $annulled] as $document) {
            $this->assertNull($document->refresh()->year_amounts);
            $this->assertSame('100.20', MoneyFactory::toDecimalString($document->amount));
        }
    }

    public function test_a_document_whose_years_do_not_add_up_to_its_total_is_left_alone(): void
    {
        $wrong = $this->oldInvoice(Invoice::class, 7, ['100.20'], amount: '102.00');

        $this->artisan('treasury:freeze-document-amounts', ['--tenant' => $this->tenant->id])
            ->expectsOutputToContain('Su total es 102.00 y sus vigencias suman 101.00.')
            ->assertExitCode(0);
        tenancy()->initialize($this->tenant);

        $this->assertNull($wrong->refresh()->year_amounts);
        $this->assertSame(0, FinancieroPosting::count());
        $this->assertSame([$wrong->getMorphClass().' 7'], Activity::where('event', 'frozen')->sole()->getProperty('left_alone'));
    }

    public function test_the_last_installment_of_an_agreement_without_payments_takes_the_difference(): void
    {
        $agreement = $this->oldAgreement(['600.10', '399.90'], ['333.33', '333.33', '333.34']);

        $this->freeze();

        $this->assertSame('1000.00', MoneyFactory::toDecimalString($agreement->refresh()->total_amount));
        $this->assertSame(['334.00', '334.00', '332.00'], $this->installmentAmounts($agreement));
        $this->assertSame(['600', '400'], array_column($agreement->year_amounts, 'total'));
    }

    public function test_a_partly_paid_agreement_ends_with_everything_paid_and_settled(): void
    {
        $this->enableTenantFeatures(TenantFeature::TreasuryLedger);
        $agreement = $this->oldAgreement(['333.10', '666.60'], ['333.23', '333.23', '333.24']);
        $this->chargeInCents($agreement);
        $first = AgreementPayment::record($agreement, [$agreement->installments()->where('number', 1)->value('id') => '333.23']);
        $this->assertSame([2023], $first->settled_years);

        $this->freeze();

        $agreement->refresh();
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($agreement->total_amount));
        $this->assertSame(['333.23', '334.00', '332.00'], $this->installmentAmounts($agreement));
        $this->assertSame(['334', '666'], array_column($agreement->year_amounts, 'total'));

        $adjustment = Transaction::where('kind', TransactionKind::ADJUSTMENT)->sole();
        $this->assertSame([$agreement->id, '0.30'], [$adjustment->source_id, MoneyFactory::toDecimalString($adjustment->amount)]);
        $this->assertSame('666.00', $this->outstanding($agreement));

        $last = $this->payTheRest($agreement);

        $standing = (new FinancieroAgreementPaymentVoucher)->voucher($last)->body()['agreement'];
        $this->assertSame(['total' => '1000', 'paid_to_date' => '1000', 'settled_to_date' => '1000', 'is_final' => true], $standing);
        $this->assertSame('0.00', $this->outstanding($agreement));
    }

    /**
     * 2023 was booked as 202, each of its concepts rounded up alone, so 2025 is
     * the one that gives the peso back: 202, 200 and 99.
     */
    public function test_what_a_payment_settled_keeps_the_pesos_it_was_booked_with(): void
    {
        $agreement = $this->agreementOfThreeYears(['403', '97.40']);
        // 2024 was 202 for the code that recorded this payment, which left it a peso short.
        AgreementPayment::record($agreement, [$agreement->installments()->where('number', 1)->value('id') => '403'])
            ->forceFill(['settled_years' => [2023]])->save();

        $this->freeze();

        $this->assertSame(['202', '200', '99'], array_column($agreement->refresh()->year_amounts, 'total'));
        $this->assertSame([2024, 2025], $this->payTheRest($agreement)->settled_years);
    }

    public function test_a_payment_that_waited_for_the_freeze_settles_the_frozen_years(): void
    {
        $agreement = $this->agreementOfThreeYears(['202', '199', '99.40']);
        AgreementPayment::record($agreement, [$agreement->installments()->where('number', 1)->value('id') => '202']);
        $readBefore = Agreement::sole();

        $this->freeze();

        $this->assertSame(['202', '200', '99'], array_column($agreement->refresh()->year_amounts, 'total'));
        // 401 paid, and the first two years are 402.
        $payment = AgreementPayment::record($readBefore, [$agreement->installments()->where('number', 2)->value('id') => '199']);
        $this->assertSame([], $payment->settled_years);
        $this->assertSame([2024, 2025], $this->payTheRest($agreement)->settled_years);
    }

    public function test_what_the_ledger_had_not_recorded_yet_goes_before_the_adjustment(): void
    {
        $agreement = $this->oldAgreement(['333.10', '666.60'], ['333.23', '333.23', '333.24']);
        $payment = AgreementPayment::record($agreement, [$agreement->installments()->where('number', 1)->value('id') => '333.23']);
        $this->enableTenantFeatures(TenantFeature::TreasuryLedger);
        $this->chargeInCents($agreement);
        $this->pendingLedgerEvent($agreement, $payment->id);

        $this->freeze();

        $this->assertNotNull($agreement->refresh()->year_amounts);
        $this->assertSame(1, Transaction::where('kind', TransactionKind::PAYMENT)->count());
        $this->assertSame('666.00', $this->outstanding($agreement));
    }

    public function test_an_agreement_whose_ledger_is_behind_is_left_alone(): void
    {
        $this->enableTenantFeatures(TenantFeature::TreasuryLedger);
        $agreement = $this->oldAgreement(['333.10', '666.60'], ['500', '499.70']);
        $this->chargeInCents($agreement);
        $this->pendingLedgerEvent($agreement, 'a payment that is gone');

        $this->freeze();

        $this->assertNull($agreement->refresh()->year_amounts);
        $this->assertSame(['500.00', '499.70'], $this->installmentAmounts($agreement));
        $this->assertSame(0, Transaction::where('kind', TransactionKind::ADJUSTMENT)->count());
    }

    public function test_annulling_a_frozen_agreement_leaves_no_debt_in_the_ledger(): void
    {
        $this->enableTenantFeatures(TenantFeature::TreasuryLedger);
        $agreement = $this->oldAgreement(['333.10', '666.60'], ['500', '499.70']);
        $this->chargeInCents($agreement);
        $this->freeze();
        $this->assertSame('1000.00', $this->outstanding($agreement->refresh()));

        $agreement->annul();

        $this->assertSame('0.00', $this->outstanding($agreement));
        $this->assertSame('0.00', MoneyFactory::toDecimalString(TaxpayerAccount::sole()->balance()));
    }

    public function test_a_fully_paid_agreement_is_not_touched(): void
    {
        $agreement = $this->oldAgreement(['100.50'], ['100.50']);
        AgreementPayment::record($agreement, [$agreement->installments()->value('id') => '100.50']);
        $this->assertNotNull($agreement->refresh()->paid_at);

        $this->freeze();

        $this->assertNull($agreement->refresh()->year_amounts);
        $this->assertSame('100.50', MoneyFactory::toDecimalString($agreement->total_amount));
    }

    public function test_an_agreement_whose_installments_do_not_add_up_to_it_is_left_alone(): void
    {
        $agreement = $this->oldAgreement(['1000'], ['500', '400']);

        $this->freeze();

        $this->assertNull($agreement->refresh()->year_amounts);
        $this->assertSame(['500.00', '400.00'], $this->installmentAmounts($agreement));
    }

    /**
     * Whatever was paid before, an agreement that could be frozen ends paid
     * and settled for its printed total, and nobody pays more than an
     * installment said.
     */
    public function test_generated_agreements_partly_paid_in_cents_end_at_their_printed_total(): void
    {
        $this->enableTenantFeatures(TenantFeature::TreasuryLedger);
        $frozen = 0;

        for ($number = 1; $number <= self::AGREEMENTS; $number++) {
            $context = "Seed {$this->generatorSeed()}, agreement {$number}.";
            $agreement = $this->generatedAgreement($number);
            $total = MoneyFactory::ceilToMajorUnit($agreement->total_amount);
            $before = $this->installmentAmounts($agreement);

            try {
                app(DocumentAmountsFreezer::class)->freeze($agreement);
            } catch (PropertyTaxCalculationException) {
                $this->assertNull($agreement->refresh()->year_amounts, $context);

                continue;
            }

            $frozen++;
            $agreement->refresh();
            $this->assertTrue($total->equals($agreement->total_amount), $context);
            $this->assertTrue($total->equals(YearAmounts::total($agreement->year_amounts)), $context);

            foreach ($this->installmentAmounts($agreement) as $index => $amount) {
                $this->assertLessThanOrEqual(ceil((float) $before[$index]), (float) $amount, $context);
            }

            $last = $this->payTheRest($agreement);
            $standing = (new FinancieroAgreementPaymentVoucher)->voucher($last)->body()['agreement'];
            $whole = MoneyFactory::toWholeUnitDecimalString($total);
            $this->assertSame(['total' => $whole, 'paid_to_date' => $whole, 'settled_to_date' => $whole, 'is_final' => true], $standing, $context);
            $this->assertSame('0.00', $this->outstanding($agreement), $context);
        }

        $this->assertGreaterThan(self::AGREEMENTS * 0.8, $frozen, "Seed {$this->generatorSeed()}: too many agreements were left alone.");
    }

    private function freeze(): void
    {
        $this->artisan('treasury:freeze-document-amounts', ['--tenant' => $this->tenant->id])->assertExitCode(0);
        tenancy()->initialize($this->tenant);
    }

    /**
     * @template T of Invoice|AuthorizedInvoice|PersuasiveInvoice
     *
     * @param  class-string<T>  $model
     * @param  list<string>  $values  what each year owes
     * @param  array<string, mixed>  $attributes
     * @return T as it was issued before documents kept their amounts
     */
    private function oldInvoice(string $model, int $consecutive, array $values, array $attributes = [], ?string $charge = null, ?string $amount = null): Invoice|AuthorizedInvoice|PersuasiveInvoice
    {
        [$property, $years] = $this->propertyOwing($values);

        $document = $model::create([
            'property_id' => $property->id,
            'consecutive' => $consecutive,
            'amount' => $amount ?? $this->decimal(array_sum(array_map($this->centsOf(...), [...$values, $charge ?? '0']))),
            'administrative_charge' => $charge,
            'years' => array_column($years, 'fiscal_year'),
            'due_date' => now()->addMonth(),
            'barcode_string' => 'the printed one',
            ...$attributes,
        ]);
        $document->assessments()->attach($this->saveAssessmentsOf($property, $years));

        return $document;
    }

    /**
     * @param  list<string>  $values
     * @param  list<string>  $installments
     */
    private function oldAgreement(array $values, array $installments): Agreement
    {
        [$property, $years] = $this->propertyOwing($values);

        return $this->agreementOf($property, $years, $installments, 1);
    }

    /**
     * 2023 and 2024 owe 100.10 of two concepts each, and 2025 a round 100.
     *
     * @param  list<string>  $installments
     */
    private function agreementOfThreeYears(array $installments): Agreement
    {
        $detail = ['value' => '100.10', 'gross_value' => '100.10', 'net_value' => '100.10', 'total' => '100.10'];
        $details = [['type' => 'property', ...$detail], ['type' => 'fire_department', ...$detail]];

        return $this->agreementOf(PropertyFactory::new()->create(), [
            ['fiscal_year' => 2023, 'details' => $details],
            ['fiscal_year' => 2024, 'details' => $details],
            $this->yearOf(2025, '100'),
        ], $installments, 1);
    }

    private function pendingLedgerEvent(Agreement $agreement, string $paymentId): void
    {
        LedgerEvent::query()->create([
            'stream' => LedgerOutbox::stream($agreement),
            'kind' => LedgerEventKind::PAYMENT,
            'source_type' => (new AgreementPayment)->getMorphClass(),
            'source_id' => $paymentId,
            'occurred_on' => now()->toDateString(),
        ]);
    }

    private function generatedAgreement(int $consecutive): Agreement
    {
        do {
            $years = $this->randomYears(6);
            $cents = array_sum(array_map(fn (array $year): int => $this->centsOf($this->totalOf($year)), $years));
        } while ($cents < 100_000);

        $count = $this->randomizer()->getInt(2, 6);
        $share = intdiv($cents, $count);
        $installments = [...array_fill(0, $count - 1, $this->decimal($share)), $this->decimal($cents - $share * ($count - 1))];

        $agreement = $this->agreementOf(PropertyFactory::new()->create(), $years, $installments, $consecutive);
        $this->chargeInCents($agreement);

        foreach ($agreement->installments()->orderBy('number')->limit($this->randomizer()->getInt(0, $count - 1))->get() as $installment) {
            AgreementPayment::record($agreement, [$installment->id => MoneyFactory::toDecimalString($installment->amount)]);
        }

        return $agreement;
    }

    /**
     * @param  list<array{fiscal_year: int, details: list<array<string, string>>}>  $years
     * @param  list<string>  $installments
     */
    private function agreementOf(Property $property, array $years, array $installments, int $consecutive): Agreement
    {
        $agreement = Agreement::create([
            'property_id' => $property->id,
            'consecutive' => $consecutive,
            'total_amount' => $this->decimal(array_sum(array_map(fn (array $year): int => $this->centsOf($this->totalOf($year)), $years))),
            'years' => array_column($years, 'fiscal_year'),
            'agreed_at' => now(),
        ]);
        $agreement->assessments()->attach($this->saveAssessmentsOf($property, $years));

        foreach ($installments as $index => $amount) {
            $agreement->installments()->create(['number' => $index + 1, 'due_date' => now()->addMonths($index + 1), 'amount' => $amount]);
        }

        return $agreement;
    }

    /**
     * @param  list<string>  $values
     * @return array{Property, list<array{fiscal_year: int, details: list<array<string, string>>}>}
     */
    private function propertyOwing(array $values): array
    {
        return [PropertyFactory::new()->create(), array_map(fn (string $value, int $index): array => $this->yearOf(2023 + $index, $value), $values, array_keys($values))];
    }

    /** As the ledger charged agreements before documents kept their amounts. */
    private function chargeInCents(Agreement $agreement): void
    {
        $entries = [];

        foreach ($agreement->assessments()->with('details', 'record')->get() as $assessment) {
            foreach ($assessment->details as $detail) {
                $interest = ($detail->interest ?? MoneyFactory::zero())->subtract($detail->interest_discount ?? MoneyFactory::zero());
                $entries[] = new LedgerEntry(LedgerConcept::from($detail->type), $detail->net_amount, $assessment->fiscal_year, $assessment->record->property_id, $assessment->record_id);

                if (! $interest->isZero()) {
                    $entries[] = new LedgerEntry(LedgerConcept::from("{$detail->type}_interest"), $interest, $assessment->fiscal_year, $assessment->record->property_id, $assessment->record_id);
                }
            }
        }

        app(TreasuryLedger::class)->charge(app(TaxpayerAccountResolver::class)->forProperty($agreement->property, max($agreement->years)), $agreement, $entries);
    }

    private function payTheRest(Agreement $agreement): AgreementPayment
    {
        $installments = $agreement->installments()->whereNull('paid_at')->orderBy('number')->get();

        return $installments->map(fn (AgreementInstallment $installment): AgreementPayment => AgreementPayment::record(
            $agreement,
            [$installment->id => MoneyFactory::toWholeUnitDecimalString($installment->amount)],
        ))->last();
    }

    /**
     * @return list<string>
     */
    private function installmentAmounts(Agreement $agreement): array
    {
        return $agreement->installments()->orderBy('number')->get()->map(fn (AgreementInstallment $installment): string => MoneyFactory::toDecimalString($installment->amount))->all();
    }

    private function outstanding(Agreement $agreement): string
    {
        return MoneyFactory::toDecimalString(array_reduce(
            app(AgreementLedger::class)->outstanding($agreement),
            fn (Money $total, LedgerEntry $entry): Money => $total->add($entry->amount),
            ImputationAllocator::total([]),
        ));
    }
}
