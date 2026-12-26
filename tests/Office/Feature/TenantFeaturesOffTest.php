<?php

namespace Tests\Office\Feature;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Jobs\Treasury\PostAgreementPaymentVoucher;
use App\Office\Jobs\Treasury\PostElectronicPaymentVoucher;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use Carbon\Carbon;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Office\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

/**
 * With every `TenantFeature` off (the default), AMS behaves as it did before
 * the ledger and the posting log, and only calls Financiero the way its
 * `master` line understands: the per-document jobs book, no ledger or posting
 * rows are written, no `main`-line field is sent, and their screens do not exist.
 */
class TenantFeaturesOffTest extends TenantTestCase
{
    use MakesBillableProperty;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [5], 'numerotipo' => 77])]);

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
    }

    public function test_every_feature_is_off_by_default(): void
    {
        foreach (TenantFeature::cases() as $feature) {
            $this->assertFalse($feature->active(), $feature->value);
        }
    }

    public function test_a_succeeded_electronic_payment_is_booked_by_its_own_job(): void
    {
        Queue::fake();
        $payment = $this->electronicPayment();

        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        Queue::assertPushed(PostElectronicPaymentVoucher::class, fn (PostElectronicPaymentVoucher $job) => $job->electronicPayment->is($payment));
        Queue::assertNotPushed(ProcessFinancieroPosting::class);
        $this->assertNothingWritten();
    }

    public function test_an_electronic_payment_voucher_carries_no_booking_cycle(): void
    {
        $payment = $this->electronicPayment();

        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/electronic-payment-voucher')
            && $request['electronic_payment_id'] === $payment->id
            && ! array_key_exists('booking_cycle', $request->data()));
        $this->assertSame(true, collect($payment->fresh()->service_data)->firstWhere('action', PostElectronicPaymentVoucher::SERVICE_DATA_ACTION)['data']['posted']);
    }

    public function test_an_electronic_payment_that_leaves_succeeded_is_not_reversed_in_financiero(): void
    {
        $payment = $this->electronicPayment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $payment->updateStatus(TransactionStatus::CANCELLED);

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'reversal'));
        $this->assertNothingWritten();
    }

    public function test_an_abono_and_its_reversal_are_booked_by_their_own_jobs(): void
    {
        Queue::fake();
        [$agreement, $installment] = $this->agreement();

        $payment = AgreementPayment::record($agreement, [$installment->id => 400]);
        $payment->forceFill(['financiero_synced_at' => now()])->save();
        $payment->reverse();

        Queue::assertPushed(PostAgreementPaymentVoucher::class, fn (PostAgreementPaymentVoucher $job) => ! $job->reversal && $job->payment->is($payment));
        Queue::assertPushed(PostAgreementPaymentVoucher::class, fn (PostAgreementPaymentVoucher $job) => $job->reversal && $job->payment->is($payment));
        Queue::assertNotPushed(ProcessFinancieroPosting::class);
        $this->assertNothingWritten();
    }

    public function test_an_abono_voucher_carries_no_staff_document(): void
    {
        [$agreement, $installment] = $this->agreement();
        $this->actingAs($this->user, 'office');

        $payment = AgreementPayment::record($agreement, [$installment->id => 400]);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/agreement-payment-voucher')
            && $request['payment_consecutive'] === $payment->consecutive
            && ! array_key_exists('user_document', $request->data()));
        $this->assertSame([5], $payment->fresh()->financiero_receipt_ids);
    }

    public function test_a_forgiveness_and_its_annulment_are_booked_by_their_own_jobs_without_a_staff_document(): void
    {
        // The forgiveness rules judge 2018 and 2019 as of this date (see `ForgivenessControllerTest`).
        Carbon::setTestNow(Carbon::parse('2026-02-01'));
        Storage::fake('local');
        $property = $this->makeBillablePropertyForYears([2018, 2019, 2026]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.forgiveness.store', $property), [
                'years' => [2018, 2019],
                'document' => UploadedFile::fake()->create('resolucion.pdf', 100),
            ])
            ->assertRedirect();
        $forgiveness = Forgiveness::firstOrFail();

        $this->actingAs($this->user, 'office')
            ->patch(route('office.treasury.properties.forgiveness.trashed_toggle', [$property, $forgiveness]))
            ->assertRedirect();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'forgiveness-vouchers')
            && ! array_key_exists('user_document', $request->data()));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'forgiveness-voucher-reversal')
            && ! array_key_exists('user_document', $request->data()));
        $this->assertSame(77, $forgiveness->fresh()->financiero_voucher_number);
        $this->assertNothingWritten();
    }

    public function test_the_ledger_and_posting_screens_do_not_exist(): void
    {
        $user = OfficeUserFactory::new()->withPermissions(Permission::FinancieroPostingsView, Permission::TaxpayerAccountsView)->create();

        $this->actingAs($user, 'office')->get(route('office.treasury.financiero_postings.index'))->assertNotFound();
        $this->actingAs($user, 'office')->get(route('office.treasury.taxpayer_accounts.index'))->assertNotFound();
    }

    public function test_the_agreement_page_shows_no_ledger_progress_nor_postings(): void
    {
        [$agreement, $installment] = $this->agreement();
        AgreementPayment::record($agreement, [$installment->id => 400], syncToFinanciero: false);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.show', [$agreement->property, $agreement]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('progress', null)->where('postings', []));
    }

    public function test_the_ledger_and_posting_commands_skip_the_tenant(): void
    {
        foreach (['treasury:backfill-agreement-ledger', 'treasury:repair-ledger', 'treasury:backfill-financiero-postings', 'treasury:dispatch-stalled-postings'] as $command) {
            $this->artisan($command, ['--tenant' => $this->tenant->id])
                ->expectsOutputToContain('skipped')
                ->assertExitCode(0);
        }
    }

    public function test_with_the_posting_log_on_an_older_financiero_leaves_electronic_payment_reversals_to_staff(): void
    {
        $this->enableTenantFeatures(TenantFeature::FinancieroPostingLog);
        Queue::fake();
        $payment = $this->electronicPayment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        FinancieroPosting::query()->update(['status' => FinancieroPostingStatus::POSTED]);

        $payment->updateStatus(TransactionStatus::CANCELLED);

        $manual = FinancieroPosting::where('operation', FinancieroPostingOperation::MANUAL_BOOKING)->sole();
        $this->assertSame(FinancieroPostingStatus::MANUAL_REQUIRED, $manual->status);
        $this->assertSame(['booking_cycle' => 0], $manual->financiero_reference);
        $this->assertSame(0, FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER_REVERSAL)->count());
    }

    public function test_with_the_posting_log_on_an_older_financiero_gets_no_booking_cycle(): void
    {
        $this->enableTenantFeatures(TenantFeature::FinancieroPostingLog);
        $payment = $this->electronicPayment();

        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $this->assertSame(FinancieroPostingStatus::POSTED, FinancieroPosting::sole()->status);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/electronic-payment-voucher')
            && ! array_key_exists('booking_cycle', $request->data()));
    }

    public function test_a_feature_forced_off_stays_off_whatever_was_stored(): void
    {
        $this->enableTenantFeatures();
        config(['features.force_off' => [TenantFeature::TreasuryLedger->value]]);

        $this->assertFalse(TenantFeature::TreasuryLedger->active());
        $this->assertTrue(TenantFeature::FinancieroPostingLog->active());
    }

    public function test_the_command_switches_a_feature_for_a_tenant(): void
    {
        $this->artisan('tenants:feature', ['feature' => 'treasury-ledger', '--tenant' => [$this->tenant->id], '--on' => true])->assertExitCode(0);
        $this->assertTrue(TenantFeature::TreasuryLedger->active($this->tenant));

        $this->artisan('tenants:feature', ['feature' => 'treasury-ledger', '--tenant' => [$this->tenant->id], '--off' => true])->assertExitCode(0);
        $this->assertFalse(TenantFeature::TreasuryLedger->active($this->tenant));

        $this->artisan('tenants:feature', ['feature' => 'nope'])->assertExitCode(1);
        $this->artisan('tenants:feature', ['feature' => 'treasury-ledger'])->assertExitCode(1);
    }

    private function assertNothingWritten(): void
    {
        $this->assertSame(0, FinancieroPosting::count());
        $this->assertSame(0, LedgerEvent::count());
        $this->assertSame(0, Transaction::count());
    }

    private function electronicPayment(): ElectronicPayment
    {
        $invoice = Invoice::create(['property_id' => PropertyFactory::new()->create()->id, 'consecutive' => 1, 'amount' => 1000, 'years' => [2024], 'due_date' => now()->addMonth()]);

        return ElectronicPayment::create(['status' => 'created', 'provider' => 'ecollect', 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => $invoice->getMorphClass()]);
    }

    /**
     * @return array{Agreement, AgreementInstallment}
     */
    private function agreement(): array
    {
        $property = PropertyFactory::new()->create();
        $statement = AccountStatement::create(['property_id' => $property->id, 'consecutive' => 1, 'years' => [2024], 'valid_before' => now()->addDays(30)]);
        $agreement = Agreement::create([
            'property_id' => $property->id,
            'account_statement_id' => $statement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);

        return [$agreement, $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000])];
    }
}
