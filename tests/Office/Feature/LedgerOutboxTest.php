<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\Ledger\AgreementLedger;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TenantTestCase;

/**
 * The ledger is written after the payment commits, so it can fail without
 * taking the payment with it, and what it missed is recorded later.
 */
class LedgerOutboxTest extends TenantTestCase
{
    private Assessment $assessment;

    private Invoice $invoice;

    private bool $ledgerIsDown = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        Http::fake(['*' => Http::response(['ok' => true])]);

        $property = PropertyFactory::new()->create(['cadastral_code' => '01-02-03']);
        PropertyOwnerFactory::new()->create(['property_id' => $property->id, 'fiscal_year' => 2024, 'is_main' => true, 'identification_number' => '800200']);
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);
        $this->assessment = Assessment::forceCreate(['fiscal_year' => 2024, 'total_value' => 900, 'total' => 1000, 'record_id' => $record->id, 'statute_id' => $statute->id]);
        AssessmentDetail::forceCreate(['type' => 'property', 'value' => 900, 'net_value' => 900, 'interest' => 100, 'total' => 1000, 'assessment_id' => $this->assessment->id]);

        $this->invoice = Invoice::create(['property_id' => $property->id, 'consecutive' => 1, 'amount' => 1000, 'years' => [2024], 'due_date' => now()->addMonth()]);
        $this->invoice->assessments()->attach($this->assessment);

        Transaction::creating(fn () => $this->ledgerIsDown ? throw new RuntimeException('ledger down') : null);
    }

    public function test_the_payment_is_committed_before_the_ledger_starts(): void
    {
        config(['database.connections.probe' => config('database.connections.'.DB::getDefaultConnection())]);
        $seen = null;
        $payment = $this->payment();
        Transaction::creating(function () use (&$seen, $payment): void {
            $seen ??= DB::connection('probe')->table('electronic_payments')->where('id', $payment->id)->value('status');
        });

        // Like an eCollect notification, which settles its payments inside a transaction of its own.
        DB::transaction(fn () => $payment->updateStatus(TransactionStatus::SUCCEEDED));
        DB::purge('probe');

        $this->assertSame(TransactionStatus::SUCCEEDED->value, $seen);
    }

    public function test_a_rolled_back_payment_leaves_nothing_for_the_ledger(): void
    {
        try {
            DB::transaction(function (): void {
                $this->payment()->updateStatus(TransactionStatus::SUCCEEDED);

                throw new RuntimeException('payment refused');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, LedgerEvent::count());
        $this->assertSame(0, Transaction::count());
    }

    public function test_an_event_whose_process_died_after_the_commit_is_recorded_by_the_repair(): void
    {
        $user = OfficeUser::factory()->create();
        $payment = $this->payment();
        $payment->forceFill(['status' => TransactionStatus::SUCCEEDED])->save();
        LedgerEvent::create([
            'stream' => LedgerOutbox::stream($payment),
            'kind' => LedgerEventKind::PAYMENT,
            'source_type' => $payment->getMorphClass(),
            'source_id' => $payment->id,
            'occurred_on' => '2026-11-03',
            'created_by' => $user->id,
        ]);

        $this->repair();
        $this->repair();

        $this->assertSame([TransactionKind::CHARGE, TransactionKind::PAYMENT], Transaction::orderBy('consecutive')->pluck('kind')->all());
        $recorded = Transaction::where('kind', TransactionKind::PAYMENT)->sole();
        $this->assertSame('2026-11-03', $recorded->occurred_on->toDateString());
        $this->assertSame($user->id, $recorded->created_by);
    }

    public function test_success_withdrawal_and_success_again_are_recorded_in_order_after_an_outage(): void
    {
        $this->ledgerIsDown = true;
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $payment->updateStatus(TransactionStatus::CANCELLED);
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        // Only the first was tried; the others wait behind it and are reported once they are old enough.
        $this->assertSame(1, LedgerEvent::overdue()->count());
        $this->travel(10)->minutes();
        $this->assertSame(3, LedgerEvent::overdue()->count());
        $this->repair(1);
        $this->assertSame(0, Transaction::count());

        $this->ledgerIsDown = false;
        $this->repair();

        $this->assertSame(
            ['charge', 'payment', 'reversal', 'reversal', 'charge', 'payment'],
            Transaction::orderBy('consecutive')->get()->map(fn (Transaction $transaction) => $transaction->kind->value)->all(),
        );
        $this->assertSame('0.00', MoneyFactory::toDecimalString(TaxpayerAccount::sole()->balance()));
        $this->assertSame(0, LedgerEvent::unrecorded()->count());
    }

    public function test_a_failure_half_way_leaves_no_partial_ledger_entry(): void
    {
        $failed = false;
        Transaction::creating(function (Transaction $transaction) use (&$failed): void {
            if ($transaction->kind === TransactionKind::PAYMENT && ! $failed) {
                $failed = true;

                throw new RuntimeException('ledger down');
            }
        });

        $this->payment()->updateStatus(TransactionStatus::SUCCEEDED);

        $this->assertSame(0, Transaction::count());

        $this->repair();
        $this->assertSame(2, Transaction::count());
    }

    public function test_an_assessment_detail_the_ledger_does_not_know_does_not_stop_the_payment(): void
    {
        AssessmentDetail::forceCreate(['type' => 'unknown_surcharge', 'value' => 1, 'net_value' => 1, 'total' => 1, 'assessment_id' => $this->assessment->id]);

        $this->payment()->updateStatus(TransactionStatus::SUCCEEDED);

        $this->assertNotNull($this->invoice->fresh()->paid_at);
        $this->assertStringContainsString('unknown_surcharge', LedgerEvent::sole()->last_error);
    }

    public function test_a_payment_of_an_invoice_annulled_since_is_still_recorded(): void
    {
        $this->ledgerIsDown = true;
        $this->payment()->updateStatus(TransactionStatus::SUCCEEDED);
        $this->invoice->fresh()->forceFill(['annulled_at' => now()])->save();
        $this->ledgerIsDown = false;

        $this->repair();

        $this->assertSame(2, Transaction::count());
    }

    public function test_abonos_missed_by_the_ledger_are_split_in_the_order_they_were_made(): void
    {
        $agreement = Agreement::create(['property_id' => $this->invoice->property_id, 'consecutive' => 4, 'total_amount' => 1000, 'years' => [2024], 'agreed_at' => now()]);
        $agreement->assessments()->attach($this->assessment);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000]);

        $this->ledgerIsDown = true;
        $first = AgreementPayment::record($agreement, [$installment->id => 150], syncToFinanciero: false);
        $this->ledgerIsDown = false;
        $second = AgreementPayment::record($agreement, [$installment->id => 200], syncToFinanciero: false);

        $this->assertSame([['property_interest', '-100.00'], ['property', '-50.00']], $this->linesOf($first));
        $this->assertSame([['property', '-200.00']], $this->linesOf($second));

        $this->ledgerIsDown = true;
        $second->reverse();
        $agreement->fresh()->annul();
        $this->assertNotNull($agreement->fresh()->annulled_at);
        $this->ledgerIsDown = false;
        $this->repair();

        $this->assertSame([], app(AgreementLedger::class)->outstanding($agreement));
        $this->assertSame('0.00', MoneyFactory::toDecimalString(TaxpayerAccount::sole()->balance()));
        $this->assertSame(6, Transaction::count());
    }

    /**
     * @return list<array{string, string}>
     */
    private function linesOf(AgreementPayment $payment): array
    {
        return Transaction::where('source_id', $payment->id)->where('kind', TransactionKind::PAYMENT)->sole()->lines
            ->map(fn ($line) => [$line->concept->value, MoneyFactory::toDecimalString($line->amount)])->all();
    }

    private function repair(int $exitCode = 0): void
    {
        $this->artisan('treasury:repair-ledger', ['--tenant' => $this->tenant->id])->assertExitCode($exitCode);

        tenancy()->initialize($this->tenant);
    }

    private function payment(): ElectronicPayment
    {
        return ElectronicPayment::create(['status' => 'created', 'provider' => 'wompi', 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $this->invoice->id, 'payable_type' => (new Invoice)->getMorphClass()]);
    }
}
