<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Ledger\TransactionLine;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Office\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class PaymentReceiptControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        $this->setUpPrincipal();
    }

    private function payInvoice(int $consecutive): void
    {
        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            'invoice_consecutive' => $consecutive,
            'amount' => 1000,
        ])->assertCreated();
    }

    public function test_store_records_a_receipt_and_marks_the_invoice_paid(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeInvoice(consecutive: 7);

        $response = $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            'invoice_consecutive' => 7,
            'amount' => 1000,
        ]);

        $response->assertCreated()->assertJsonPath('consecutive', 1);
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_a_ledger_failure_never_refuses_a_cash_desk_receipt_or_its_reversal(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeBilledInvoice(consecutive: 7);
        $broken = true;
        Transaction::creating(function () use (&$broken): void {
            if ($broken) {
                throw new RuntimeException('ledger down');
            }
        });

        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), ['invoice_consecutive' => 7, 'amount' => 1310])->assertCreated();

        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertSame(FinancieroPostingStatus::EXTERNAL, FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER)->sole()->status);

        $this->deleteJson(route('office.api.financiero.property-tax.payment-receipts.destroy_for_invoice', 7))->assertOk();

        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(0, Transaction::count());
        $this->assertSame(2, LedgerEvent::unrecorded()->count());

        $broken = false;
        $this->artisan('treasury:repair-ledger', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        tenancy()->initialize($this->tenant);
        $this->assertSame(['charge', 'payment', 'reversal', 'reversal'], Transaction::orderBy('consecutive')->get()->map(fn (Transaction $transaction) => $transaction->kind->value)->all());
        $this->assertSame(Transaction::where('kind', 'payment')->sole()->id, FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER)->sole()->transaction_id);
    }

    public function test_receipts_get_consecutive_numbers_in_sequence(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->makeInvoice(consecutive: 7);
        $this->makeInvoice(consecutive: 8);

        $this->payInvoice(7);
        $this->payInvoice(8);

        $this->assertSame([1, 2], PaymentReceipt::orderBy('consecutive')->pluck('consecutive')->all());
    }

    public function test_store_requires_an_existing_invoice_and_the_write_ability(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), ['invoice_consecutive' => 99, 'amount' => 10])
            ->assertUnprocessable();

        $this->actAsFinanciero(['property-tax:read']);
        $this->makeInvoice(consecutive: 7);
        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), ['invoice_consecutive' => 7, 'amount' => 10])
            ->assertForbidden();
    }

    public function test_a_receipt_keeps_financieros_receipt_number_and_accepts_an_allocation_that_settles_every_year(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeBilledInvoice(consecutive: 7);

        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            'invoice_consecutive' => 7,
            'amount' => 1310,
            'financiero_receipt_number' => 48266,
            'allocation' => [
                ['fiscal_year' => 2023, 'concept' => 'property', 'amount' => 800],
                ['fiscal_year' => 2024, 'concept' => 'fire_department', 'amount' => 300],
                ['fiscal_year' => 2024, 'concept' => 'fire_department_interest', 'amount' => 60],
                ['fiscal_year' => 2024, 'concept' => 'street_lighting', 'amount' => 150],
            ],
        ])->assertCreated()->assertJsonPath('financiero_receipt_number', 48266);

        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_the_ledger_keeps_the_allocation_financiero_booked(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeBilledInvoice(consecutive: 7);

        // A peso of 2024 moved from the surcharge to its interest, as Financiero's rounding may do.
        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            'invoice_consecutive' => 7,
            'amount' => 1310,
            'allocation' => [
                ['fiscal_year' => 2023, 'concept' => 'property', 'amount' => 800],
                ['fiscal_year' => 2024, 'concept' => 'fire_department', 'amount' => 299],
                ['fiscal_year' => 2024, 'concept' => 'fire_department_interest', 'amount' => 61],
                ['fiscal_year' => 2024, 'concept' => 'street_lighting', 'amount' => 150],
            ],
        ])->assertCreated();

        $payment = Transaction::where('kind', 'payment')->sole();
        $this->assertSame('1310.00', MoneyFactory::toDecimalString($payment->amount));
        $this->assertSame([
            [2023, 'property', '-800.00'],
            [2024, 'fire_department', '-299.00'],
            [2024, 'fire_department_interest', '-61.00'],
            [2024, 'street_lighting', '-150.00'],
        ], $payment->lines->map(fn (TransactionLine $line) => [$line->fiscal_year, $line->concept->value, MoneyFactory::toDecimalString($line->amount)])->all());
        $this->assertEqualsCanonicalizing(
            $invoice->assessments()->pluck('record_id')->all(),
            $payment->lines->pluck('property_record_id')->unique()->values()->all(),
        );
        $this->assertSame([], app(TreasuryLedger::class)->outstanding(Transaction::query()));
    }

    public function test_an_allocation_that_leaves_a_year_partly_unpaid_is_refused(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeBilledInvoice(consecutive: 7);

        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            'invoice_consecutive' => 7,
            'amount' => 1210,
            'allocation' => [
                ['fiscal_year' => 2023, 'concept' => 'property', 'amount' => 700],
                ['fiscal_year' => 2024, 'concept' => 'fire_department', 'amount' => 510],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('allocation');

        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_an_allocation_must_add_up_to_the_amount_and_name_known_concepts(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->makeBilledInvoice(consecutive: 7);

        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            'invoice_consecutive' => 7,
            'amount' => 1310,
            'allocation' => [['fiscal_year' => 2023, 'concept' => 'property', 'amount' => 800]],
        ])->assertUnprocessable()->assertJsonValidationErrors('allocation');

        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            'invoice_consecutive' => 7,
            'amount' => 800,
            'allocation' => [['fiscal_year' => 2023, 'concept' => 'predial', 'amount' => 800]],
        ])->assertUnprocessable()->assertJsonValidationErrors('allocation.0.concept');
    }

    public function test_destroy_reverses_the_receipt_and_unmarks_the_invoice(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeInvoice(consecutive: 7);
        $this->payInvoice(7);

        $this->deleteJson(route('office.api.financiero.property-tax.payment-receipts.destroy', 1))->assertOk();

        $this->assertNotNull(PaymentReceipt::first()->reversed_at);
        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_destroy_for_invoice_reverses_its_latest_active_receipt(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeInvoice(consecutive: 7);
        $this->payInvoice(7);

        $this->deleteJson(route('office.api.financiero.property-tax.payment-receipts.destroy_for_invoice', 7))->assertOk();

        $this->assertNotNull(PaymentReceipt::first()->reversed_at);
        $this->assertNull($invoice->fresh()->paid_at);

        $this->deleteJson(route('office.api.financiero.property-tax.payment-receipts.destroy_for_invoice', 7))->assertNotFound();
    }

    public function test_destroy_for_invoice_reverses_an_authorized_invoices_latest_active_receipt(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $authorized = AuthorizedInvoice::create([
            'property_id' => PropertyFactory::new()->create()->id,
            'consecutive' => 8,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);
        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            'authorized_invoice_consecutive' => 8,
            'amount' => 1000,
        ])->assertCreated();
        $this->assertNotNull($authorized->fresh()->paid_at);

        $this->deleteJson(route('office.api.financiero.property-tax.payment-receipts.destroy_for_invoice', 8))->assertOk();

        $this->assertNotNull(PaymentReceipt::first()->reversed_at);
        $this->assertNull($authorized->fresh()->paid_at);
    }

    /**
     * @param  int  $charge  the document's administrative charge, above its 1310
     */
    #[DataProvider('receivedAmounts')]
    public function test_what_an_older_release_received_may_only_carry_its_fee_or_lack_an_agreements_charge(bool $isAuthorized, int $charge, string $amount, ?string $fee, ?string $shortfall): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $document = $this->makeBilledInvoice(consecutive: 7, administrativeCharge: $charge);

        if ($isAuthorized) {
            $assessments = $document->assessments()->pluck('property_tax_assessments.id');
            $attributes = $document->only(['property_id', 'consecutive', 'amount', 'administrative_charge', 'years', 'due_date']);
            $document->delete();
            $document = AuthorizedInvoice::create($attributes);
            $document->assessments()->attach($assessments);
        }

        $response = $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            ($isAuthorized ? 'authorized_invoice_consecutive' : 'invoice_consecutive') => 7,
            'amount' => $amount,
        ]);

        if ($fee === null) {
            $response->assertUnprocessable()->assertJsonPath('code', 'data.amount_mismatch')->assertJsonValidationErrors('amount');
            $this->assertNull($document->fresh()->paid_at);

            return;
        }

        $response->assertCreated();
        $this->assertSame(MoneyFactory::toDecimalString($document->amount), MoneyFactory::toDecimalString(PaymentReceipt::sole()->amount));
        $this->assertSame(
            ['amount' => MoneyFactory::toDecimalString(MoneyFactory::fromDecimalString($amount)), 'desk_fee' => $fee, 'shortfall' => $shortfall],
            FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER)->sole()->payload,
        );
    }

    /**
     * @return array<string, array{bool, int, string, string|null, string|null}>
     */
    public static function receivedAmounts(): array
    {
        return [
            'the document' => [false, 0, '1310.00', '0.00', '0.00'],
            'its fee' => [false, 0, '6310', '5000.00', '0.00'],
            'the largest fee' => [false, 0, '101310', '100000.00', '0.00'],
            'more than a fee' => [false, 0, '101311', null, null],
            'a peso short' => [false, 0, '1309', null, null],
            'an invoice without its charge' => [false, 5000, '1310', null, null],
            'an agreement payment without the charge' => [true, 5000, '1310', '0.00', '5000.00'],
            'and a peso less per year' => [true, 5000, '1308', '0.00', '5002.00'],
            'and one less' => [true, 5000, '1307', null, null],
        ];
    }

    public function test_an_older_release_that_repeats_a_receipt_gets_the_same_one(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->makeBilledInvoice(consecutive: 7);
        $pay = fn (int $amount, ?int $number = 501) => $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), ['invoice_consecutive' => 7, 'amount' => $amount, 'financiero_receipt_number' => $number]);

        $first = $pay(6310)->assertCreated()->json('id');
        $pay(6310)->assertOk()->assertJsonPath('id', $first);

        $pay(1310)->assertConflict()->assertJsonPath('code', 'data.document_paid');
        $pay(6310, 502)->assertConflict()->assertJsonPath('paid_by', 'payment_receipt');
        $pay(6310, null)->assertConflict();
        $this->assertSame(1, PaymentReceipt::count());

        PaymentReceipt::sole()->reverse();
        $this->assertNotSame($first, $pay(6310)->assertCreated()->json('id'));
    }

    public function test_an_older_release_does_not_pay_an_annulled_invoice(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeInvoice(consecutive: 7);
        $invoice->annul();

        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), ['invoice_consecutive' => 7, 'amount' => 1000])
            ->assertConflict()->assertJsonPath('code', 'data.document_annulled');

        $this->assertTrue($invoice->fresh()->isAnnulled());
    }
}
