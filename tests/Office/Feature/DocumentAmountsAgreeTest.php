<?php

namespace Tests\Office\Feature;

use App\Models\ElectronicPaymentSetting;
use App\Office\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Ledger\TransactionLine;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use App\Office\Services\Financiero\Treasury\FinancieroExemptionVoucher;
use App\Office\Services\Financiero\Treasury\FinancieroForgivenessVoucher;
use App\Office\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use App\Office\Services\Treasury\Ledger\DocumentLedger;
use App\Office\Services\Treasury\PropertyTaxBarcodeService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Services\Treasury\WompiElectronicPaymentService;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Tests\Office\Feature\Concerns\GeneratesAssessments;
use Tests\TenantTestCase;

/**
 * What is printed, what the barcode and the gateways charge, what Financiero
 * is told and books, and what the ledger records are the same pesos.
 */
class DocumentAmountsAgreeTest extends TenantTestCase
{
    use GeneratesAssessments;

    private const DOCUMENTS = 25;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->enableTenantFeatures();
        DocumentSetting::current()->fill(['barcode_prefix' => '415', 'barcode_code' => '7709998000001'])->save();
    }

    public function test_generated_documents_say_the_same_pesos_everywhere(): void
    {
        for ($number = 1; $number <= self::DOCUMENTS; $number++) {
            $context = "Seed {$this->generatorSeed()}, document {$number}.";
            $statement = $this->statement($number);
            $assessments = $statement->assessments()->with('statute')->get();

            $invoice = Invoice::create([
                'property_id' => $statement->property_id,
                'consecutive' => $number * 10,
                'years' => $statement->years,
                'due_date' => now()->addMonth(),
                ...app(PropertyTaxDocumentGenerationService::class)->amountsFor($assessments->all()),
            ]);
            $invoice->assessments()->attach($assessments);
            $this->assertSame(MoneyFactory::toDecimalString($invoice->amount), $statement->refresh()->total, $context);
            $this->assertSameEverywhere($invoice->refresh(), $context);
            $invoice->forceFill(['annulled_at' => now()])->saveQuietly();

            $chosen = $assessments->random($this->randomizer()->getInt(1, $assessments->count()));
            $authorized = app(PropertyTaxDocumentGenerationService::class)->generateAuthorizedInvoiceFromAccountStatement($statement, $chosen->modelKeys());
            $this->assertSame(
                collect($statement->year_amounts)->whereIn('fiscal_year', $chosen->pluck('fiscal_year'))->pluck('property')->values()->all(),
                array_column($authorized->year_amounts, 'property'),
                $context,
            );
            $this->assertSameEverywhere($authorized->refresh(), $context);

            $rows = YearAmounts::copy($statement->year_amounts, $chosen->pluck('fiscal_year')->all());
            $owed = YearAmounts::total($rows);

            if ($owed->isPositive()) {
                $agreement = app(PropertyTaxDocumentGenerationService::class)->createAgreementFromAccountStatement(
                    $statement,
                    [['due_date' => now()->addMonth(), 'amount' => MoneyFactory::toDecimalString($owed)]],
                    $chosen->modelKeys(),
                );
                $this->assertSame($rows, $agreement->refresh()->year_amounts, $context);
            }

            $total = $statement->total;
            $this->assertSame($total, $statement->forceFill(['year_amounts' => null])->total, "{$context} A statement from before it kept its amounts.");
        }
    }

    public function test_a_settlement_whose_years_do_not_add_up_to_it_is_refused_before_sending(): void
    {
        $statement = $this->statement(1);
        $rows = YearAmounts::copy($statement->year_amounts, $statement->years);
        $attributes = ['property_id' => $statement->property_id, 'consecutive' => 1, 'year_amounts' => $rows, 'amount' => YearAmounts::total($rows)];

        foreach ([
            [new FinancieroForgivenessVoucher, Forgiveness::create([...$attributes, 'years' => $statement->years])],
            [new FinancieroExemptionVoucher, Exemption::create([...$attributes, 'kind' => 'exoneration'])],
        ] as [$voucher, $settlement]) {
            $this->assertSame(MoneyFactory::toWholeUnitDecimalString($settlement->amount), $voucher->voucher($settlement)->body()['amount']);

            $settlement->amount = $settlement->amount->add(MoneyFactory::fromDecimalString('1'));

            try {
                $voucher->voucher($settlement);
                $this->fail($settlement::class.' was built with another total.');
            } catch (BridgeException $exception) {
                $this->assertSame('data.amount_mismatch', $exception->answer->code);
            }
        }
    }

    public function test_the_ledger_records_a_payment_in_cents_as_it_was_booked(): void
    {
        $property = PropertyFactory::new()->create();
        $invoice = Invoice::create(['property_id' => $property->id, 'consecutive' => 1, 'years' => [2025], 'due_date' => now()->addMonth(), 'amount' => '100.50']);
        $invoice->assessments()->attach($this->saveAssessmentsOf($property, [$this->yearOf(2025, '100.50')]));

        $paid = app(DocumentLedger::class)->recordPayment($this->paymentOf($invoice), $invoice, $invoice->amount);

        $this->assertSame('101.00', MoneyFactory::toDecimalString($paid->amount));
        $this->assertSame('0.00', MoneyFactory::toDecimalString($paid->account->balance()));
    }

    public function test_a_payment_that_is_not_what_the_document_charges_is_refused_before_sending(): void
    {
        $statement = $this->statement(1);
        $invoice = Invoice::create([
            'property_id' => $statement->property_id, 'consecutive' => 10, 'years' => $statement->years, 'due_date' => now()->addMonth(),
            ...app(PropertyTaxDocumentGenerationService::class)->amountsFor($statement->assessments()->with('statute')->get()->all()),
        ]);
        $rows = $invoice->year_amounts;
        $payment = $this->paymentOf($invoice);
        $brokenYear = $rows;
        $brokenYear[0]['property'] = (string) ((int) $rows[0]['property'] + 1);
        $wrongDiscount = $rows;
        $wrongDiscount[0]['property_interest_discount'] = (string) ((int) $rows[0]['property_interest'] + 1);
        $cents = $rows;
        $cents[0]['gross_property'] = '10.50';

        foreach ([
            'another payment' => fn () => $payment->forceFill(['amount' => $invoice->amount->add(MoneyFactory::fromDecimalString('1'))]),
            'another total' => fn () => $invoice->forceFill(['amount' => $invoice->amount->add(MoneyFactory::fromDecimalString('1'))]),
            'a year that does not add up' => fn () => $invoice->forceFill(['year_amounts' => $brokenYear]),
            'a discount above the interest' => fn () => $invoice->forceFill(['year_amounts' => $wrongDiscount]),
            'cents' => fn () => $invoice->forceFill(['year_amounts' => $cents]),
        ] as $case => $break) {
            $break();
            $invoice->saveQuietly();
            $payment->saveQuietly();

            try {
                (new FinancieroElectronicPaymentVoucher)->voucher($payment->fresh());
                $this->fail("A voucher with {$case} was built.");
            } catch (BridgeException $exception) {
                $this->assertSame('data.amount_mismatch', $exception->answer->code, $case);
            }

            $invoice->forceFill(['year_amounts' => $rows, 'amount' => YearAmounts::total($rows)])->saveQuietly();
            $payment->forceFill(['amount' => YearAmounts::total($rows)])->saveQuietly();
        }

        $this->assertNotNull((new FinancieroElectronicPaymentVoucher)->voucher($payment->fresh()));
    }

    private function assertSameEverywhere(Invoice|AuthorizedInvoice $document, string $context): void
    {
        $context .= ' '.$document->getMorphClass();
        $pesos = MoneyFactory::toWholeUnitDecimalString($document->amount);
        $this->assertSame("{$pesos}.00", MoneyFactory::toDecimalString($document->amount), $context);
        $this->assertSame($pesos, MoneyFactory::toWholeUnitDecimalString(YearAmounts::total($document->year_amounts)), $context);

        $printed = $this->printed($document);
        $this->assertStringContainsString('$'.number_format((int) $pesos, 0, ',', '.'), $printed, $context);

        foreach ($document->year_amounts as $year) {
            $this->assertStringContainsString('$'.number_format($year['total'] - $year['administrative_charge'], 0, ',', '.'), $printed, $context);
        }

        $barcode = app(PropertyTaxBarcodeService::class)->generate($document->consecutive, $document->amount, $document->due_date);
        $this->assertStringContainsString('(3900)'.str_pad($pesos, 10, '0', STR_PAD_LEFT), $barcode['human'], $context);

        $query = app(InvoiceQueryController::class)->store(Request::create('/', 'POST', ['ReferenceArray' => [['Reference2' => (string) $document->consecutive, 'ServiceCode' => '01']]]))->getData(true);
        $this->assertSame([$pesos], $query['RecordsArray'][0]['ValueDateArray'], $context);

        $payment = $this->paymentOf($document);
        (new WompiElectronicPaymentService(new ElectronicPaymentSetting(['type' => 'wompi', 'settings' => ['public_key' => 'pub', 'integrity_secret' => 'secret', 'test_mode' => true]])))->createTransaction($payment);
        $this->assertStringContainsString("amount-in-cents={$pesos}00&", $payment->payment_url, $context);

        $sync = app(FinancieroPropertyTaxLiquidation::class)->message($document, revision: 1)->body();
        $this->assertSame($pesos, $sync['total'], $context);
        $this->assertSame((int) $pesos, array_sum(array_column($sync['years'], 'total')), $context);

        $voucher = (new FinancieroElectronicPaymentVoucher)->voucher($payment)->body();
        $details = collect($voucher['assessments'])->flatMap(fn (array $year): array => $year['details'])->sum(fn (array $detail): int => (int) $detail['total']);
        $this->assertSame([$pesos, (int) $pesos], [$voucher['amount'], $details + (int) $voucher['administrative_charge']], $context);

        $paid = app(DocumentLedger::class)->recordPayment($payment, $document, $payment->amount);
        $this->assertSame("{$pesos}.00", MoneyFactory::toDecimalString($paid->amount), $context);
        $this->assertSame('0.00', MoneyFactory::toDecimalString(MoneyFactory::fromDecimalString((string) TransactionLine::whereHas('transaction', fn ($query) => $query->where('source_id', $payment->id))->sum('amount'))), $context);
        $this->assertSame(0, TransactionLine::where('concept', 'credit_balance')->count(), $context);
    }

    private function printed(Invoice|AuthorizedInvoice $document): string
    {
        $document->load('assessments.details.conceptRate.concept', 'assessments.record', 'property');

        return view('pdf.treasury.property-tax.partials.invoice-content', ['invoice' => $document, 'property' => $document->property])->render();
    }

    private function paymentOf(Invoice|AuthorizedInvoice $document): ElectronicPayment
    {
        return ElectronicPayment::create([
            'status' => 'created', 'provider' => 'wompi', 'amount' => $document->amount, 'currency' => 'COP', 'redirect_url' => 'https://example.test',
            'payable_id' => $document->id, 'payable_type' => $document->getMorphClass(),
        ]);
    }

    /** An account statement of a property that owes up to eight generated years. */
    private function statement(int $consecutive): AccountStatement
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2018, 'identification_number' => (string) (900000 + $consecutive), 'is_main' => true])
            ->create();
        Statute::query()->updateOrCreate(['name' => 'Test statute'], ['applies_from_year' => 2000, 'administrative_charge' => $this->randomCharge()]);
        $assessments = collect($this->saveAssessmentsOf($property, $this->randomYears(8)))->each(fn (Assessment $assessment) => $assessment->load('statute'));
        $amounts = app(PropertyTaxDocumentGenerationService::class)->amountsFor($assessments->all());
        unset($amounts['amount']);

        $statement = AccountStatement::create([
            'property_id' => $property->id, 'consecutive' => $consecutive, 'years' => $assessments->pluck('fiscal_year')->all(), 'valid_before' => now()->addMonth(), ...$amounts,
        ]);
        $statement->assessments()->attach($assessments);

        return $statement;
    }
}
