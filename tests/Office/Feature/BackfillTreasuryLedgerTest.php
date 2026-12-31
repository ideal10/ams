<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Jobs\Treasury\PostAgreementPaymentVoucher;
use App\Office\Jobs\Treasury\PostSettlementVoucher;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\Financiero\Handlers\ElectronicPaymentVoucherHandler;
use App\Office\Services\Treasury\Ledger\AgreementLedger;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Concerns\MakesYearAmounts;
use Tests\TenantTestCase;

class BackfillTreasuryLedgerTest extends TenantTestCase
{
    use MakesYearAmounts;

    private Agreement $agreement;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        $this->actingAs(OfficeUserFactory::new()->create(['identification_number' => '1010']), 'office');

        Http::fake(fn (Request $request) => Http::response(['ok' => true, 'reversed' => true, 'outcome' => str_ends_with($request->url(), '-reversal') ? 'reversed' : 'booked']));

        $property = PropertyFactory::new()->create();
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2023]);
        $this->agreement = Agreement::create(['property_id' => $property->id, 'consecutive' => 4, 'total_amount' => 1000, 'years' => [2024], 'agreed_at' => now()]);
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);
        $assessment = Assessment::forceCreate(['fiscal_year' => 2024, 'total_value' => 800, 'total' => 1000, 'record_id' => $record->id, 'statute_id' => $statute->id]);
        AssessmentDetail::forceCreate(['type' => 'property', 'value' => 800, 'net_value' => 800, 'interest' => 200, 'total' => 1000, 'assessment_id' => $assessment->id]);
        $this->agreement->assessments()->attach($assessment);
        $this->agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000]);
    }

    public function test_agreements_from_before_the_ledger_are_charged_and_their_abonos_replayed_once(): void
    {
        $installment = $this->agreement->installments()->sole();
        $first = AgreementPayment::record($this->agreement, [$installment->id => 300], syncToFinanciero: false);
        $second = AgreementPayment::record($this->agreement, [$installment->id => 100], syncToFinanciero: false);
        $second->reverse();
        $this->forgetLedger();

        $this->artisan('treasury:backfill-agreement-ledger', ['--tenant' => $this->tenant->id])->assertExitCode(0);
        $this->artisan('treasury:backfill-agreement-ledger', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        tenancy()->initialize($this->tenant);
        $this->assertSame(4, Transaction::count());
        $this->assertSame(['200.00', '100.00'], array_map(
            fn (array $row) => MoneyFactory::toDecimalString($row['paid']),
            app(AgreementLedger::class)->progress($this->agreement),
        ));
        $this->assertNotNull($first->fresh());
    }

    public function test_an_abono_on_an_agreement_not_yet_in_the_ledger_replays_the_earlier_ones_first(): void
    {
        $installment = $this->agreement->installments()->sole();
        AgreementPayment::record($this->agreement, [$installment->id => 300], syncToFinanciero: false);
        $this->forgetLedger();

        AgreementPayment::record($this->agreement, [$installment->id => 300], syncToFinanciero: false);

        $this->assertSame(['200.00', '400.00'], array_map(
            fn (array $row) => MoneyFactory::toDecimalString($row['paid']),
            app(AgreementLedger::class)->progress($this->agreement),
        ));
    }

    public function test_postings_are_rebuilt_from_the_legacy_sync_columns(): void
    {
        $installment = $this->agreement->installments()->sole();
        $posted = AgreementPayment::record($this->agreement, [$installment->id => 300], syncToFinanciero: false);
        $failed = AgreementPayment::record($this->agreement, [$installment->id => 300], syncToFinanciero: false);
        $posted->forceFill(['financiero_synced_at' => now(), 'financiero_receipt_ids' => [9]])->saveQuietly();
        $failed->forceFill(['financiero_sync_error' => 'timeout'])->saveQuietly();

        $invoice = Invoice::create(['property_id' => $this->agreement->property_id, 'consecutive' => 1, 'amount' => 1000, 'year_amounts' => $this->yearAmounts(1000), 'years' => [2024], 'due_date' => now()->addMonth()]);
        $unsent = ElectronicPayment::create(['status' => TransactionStatus::SUCCEEDED, 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => (new Invoice)->getMorphClass()]);
        $reversible = ElectronicPayment::create(['status' => TransactionStatus::CANCELLED, 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => (new Invoice)->getMorphClass()]);
        $reversible->insertServiceData(ElectronicPaymentVoucherHandler::SERVICE_DATA_ACTION, ['posted' => true]);
        $reversible->save();
        FinancieroPosting::query()->delete();

        $this->artisan('treasury:backfill-financiero-postings', ['--tenant' => $this->tenant->id])->assertExitCode(0);
        $this->artisan('treasury:backfill-financiero-postings', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        tenancy()->initialize($this->tenant);
        $status = fn ($postable, FinancieroPostingOperation $operation = FinancieroPostingOperation::VOUCHER) => FinancieroPosting::where('postable_id', $postable->id)->where('operation', $operation)->sole()->status;
        $this->assertSame(FinancieroPostingStatus::POSTED, $status($posted));
        $this->assertSame(['id_recibos' => [9]], FinancieroPosting::where('postable_id', $posted->id)->sole()->financiero_reference);
        $this->assertSame(FinancieroPostingStatus::FAILED, $status($failed));
        $this->assertSame(FinancieroPostingStatus::FAILED, $status($unsent));
        $this->assertSame(FinancieroPostingStatus::POSTED, $status($reversible));
        $this->assertSame(FinancieroPostingStatus::FAILED, $status($reversible, FinancieroPostingOperation::VOUCHER_REVERSAL));
        $this->assertSame(5, FinancieroPosting::count());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'voucher'));
    }

    public function test_documents_withdrawn_between_the_deploy_and_the_backfill_owe_nothing_more(): void
    {
        $invoice = Invoice::create(['property_id' => $this->agreement->property_id, 'consecutive' => 1, 'amount' => 1000, 'year_amounts' => $this->yearAmounts(1000), 'years' => [2024], 'due_date' => now()->addMonth()]);
        $payment = ElectronicPayment::create(['status' => TransactionStatus::SUCCEEDED, 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => (new Invoice)->getMorphClass()]);
        $payment->insertServiceData(ElectronicPaymentVoucherHandler::SERVICE_DATA_ACTION, ['posted' => true]);
        $payment->save();
        $abono = AgreementPayment::record($this->agreement, [$this->agreement->installments()->sole()->id => 300], syncToFinanciero: false);
        $abono->forceFill(['financiero_synced_at' => now()])->saveQuietly();
        FinancieroPosting::query()->delete();

        $this->financieroSpeaks();
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $abono->reverse();
        $this->artisan('treasury:backfill-financiero-postings', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        tenancy()->initialize($this->tenant);
        $postings = fn ($postable): array => FinancieroPosting::where('postable_id', $postable->id)->orderBy('id')->get()
            ->map(fn (FinancieroPosting $posting): array => [$posting->operation, $posting->booking_cycle, $posting->status])->all();
        $reversedOnly = [[FinancieroPostingOperation::VOUCHER_REVERSAL, 0, FinancieroPostingStatus::POSTED]];
        $this->assertSame($reversedOnly, $postings($payment));
        $this->assertSame($reversedOnly, $postings($abono));

        $payment->fresh()->updateStatus(TransactionStatus::SUCCEEDED);

        $this->assertSame([...$reversedOnly, [FinancieroPostingOperation::VOUCHER, 1, FinancieroPostingStatus::POSTED]], $postings($payment));
    }

    public function test_the_payment_of_an_annulled_invoice_gets_its_posting_too(): void
    {
        $invoice = Invoice::create(['property_id' => $this->agreement->property_id, 'consecutive' => 1, 'amount' => 1000, 'year_amounts' => $this->yearAmounts(1000), 'years' => [2024], 'due_date' => now()->addMonth()]);
        $payment = ElectronicPayment::create(['status' => TransactionStatus::SUCCEEDED, 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => (new Invoice)->getMorphClass()]);
        $invoice->annul();

        $this->artisan('treasury:list-unposted-vouchers', ['--tenant' => $this->tenant->id])->expectsOutputToContain($payment->id)->assertExitCode(1);
        $this->artisan('treasury:backfill-financiero-postings', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        tenancy()->initialize($this->tenant);
        $this->assertSame(FinancieroPostingStatus::FAILED, FinancieroPosting::where('postable_id', $payment->id)->sole()->status);
    }

    public function test_an_abono_whose_old_job_is_still_queued_is_booked_after_the_backfill(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [7]])]);
        $installment = $this->agreement->installments()->sole();
        $payment = AgreementPayment::record($this->agreement, [$installment->id => 300], officeUserId: auth('office')->id(), syncToFinanciero: false);
        FinancieroPosting::query()->delete();
        $this->artisan('treasury:backfill-financiero-postings', ['--tenant' => $this->tenant->id])->assertExitCode(0);
        tenancy()->initialize($this->tenant);
        $this->assertSame(FinancieroPostingStatus::EXTERNAL, FinancieroPosting::sole()->status);

        PostAgreementPaymentVoucher::dispatchSync($payment);
        PostAgreementPaymentVoucher::dispatchSync($payment);

        $this->assertSame(FinancieroPostingStatus::POSTED, FinancieroPosting::sole()->status);
        $this->assertCount(1, Http::recorded(fn ($request) => str_ends_with($request->url(), 'agreement-payment-voucher')));
    }

    public function test_an_annulment_whose_old_job_is_still_queued_is_reversed_after_the_backfill(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);
        // Booked, then annulled: the columns still describe the booking, since the reversal's job has not run.
        $document = Forgiveness::create(['property_id' => $this->agreement->property_id, 'consecutive' => 1, 'years' => [2024], 'amount' => 1000, 'financiero_synced_at' => now()]);
        $document->annul();
        $this->artisan('treasury:backfill-financiero-postings', ['--tenant' => $this->tenant->id])->assertExitCode(0);
        tenancy()->initialize($this->tenant);

        app()->call([new PostSettlementVoucher($document, reversal: true), 'handle']);

        $this->assertCount(1, Http::recorded(fn ($request) => str_ends_with($request->url(), 'forgiveness-voucher-reversal')));
        $this->assertSame([FinancieroPostingStatus::POSTED], FinancieroPosting::where('postable_id', $document->id)->pluck('status')->unique()->all());
    }

    /**
     * Leaves the ledger as it was before it existed.
     */
    private function forgetLedger(): void
    {
        Transaction::query()->whereNotNull('reverses_transaction_id')->delete();
        Transaction::query()->delete();
    }
}
