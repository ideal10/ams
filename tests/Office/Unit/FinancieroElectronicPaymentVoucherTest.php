<?php

namespace Tests\Office\Unit;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Financiero\Handlers\ElectronicPaymentVoucherHandler;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class FinancieroElectronicPaymentVoucherTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();
    }

    public function test_posts_a_self_contained_payload_for_the_invoice(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $property = PropertyFactory::new()->create(['cadastral_code' => '01-02-03']);
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);

        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);

        $assessment = Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => 1000,
            'total' => 1000,
            'record_id' => $record->id,
            'statute_id' => $statute->id,
        ]);
        AssessmentDetail::forceCreate([
            'type' => 'property',
            'value' => 1000,
            'net_value' => 1000,
            'total' => 1000,
            'assessment_id' => $assessment->id,
        ]);
        $invoice->assessments()->attach($assessment);

        $payment = ElectronicPayment::create([
            'status' => 'succeeded',
            'provider' => 'wompi',
            'amount' => 1000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $this->send($payment);

        Http::assertSent(function ($request) use ($payment) {
            return str_contains($request->url(), 'electronic-payment-voucher')
                && $request['electronic_payment_id'] === $payment->id
                && $request['payable_consecutive'] === 1
                && $request['cadastral_code'] === '01-02-03'
                && $request['amount'] === '1000'
                && $request['payment_provider'] === 'wompi'
                && (int) $request['assessments'][0]['fiscal_year'] === 2024
                && $request['assessments'][0]['details'][0]['type'] === 'property';
        });
    }

    private function succeededInvoicePayment(): ElectronicPayment
    {
        $property = PropertyFactory::new()->create();
        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);

        return ElectronicPayment::create([
            'status' => 'succeeded',
            'amount' => 1000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);
    }

    public function test_payload_carries_the_debit_account_and_per_detail_discounts(): void
    {
        $this->updateEntitySettings(['bank_account' => '111005']);
        Http::fake(['*' => Http::response(['ok' => true])]);

        $payment = $this->succeededInvoicePayment();
        $record = PropertyRecordFactory::new()->for($payment->payable->property)->create(['fiscal_year' => 2024]);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);
        $assessment = Assessment::forceCreate([
            'fiscal_year' => 2024, 'total_value' => 1000, 'total' => 1000, 'record_id' => $record->id, 'statute_id' => $statute->id,
        ]);
        AssessmentDetail::forceCreate([
            'type' => 'property', 'value' => 1100, 'gross_value' => 1100, 'net_value' => 1000,
            'incentive_discount' => 100, 'interest' => 0, 'interest_discount' => 0, 'total' => 1000, 'assessment_id' => $assessment->id,
        ]);
        $payment->payable->assessments()->attach($assessment);

        $this->send($payment->fresh());

        Http::assertSent(fn ($request) => $request['debit_account'] === '111005'
            && $request['administrative_charge'] === '0'
            && $request['assessments'][0]['details'][0]['gross_value'] === '1100'
            && $request['assessments'][0]['details'][0]['incentive_discount'] === '100');
    }

    public function test_detail_totals_are_reconciled_to_sum_to_the_paid_amount(): void
    {
        // Each detail total (524.50, 524.49) ceils to 525 on its own, summing
        // to 1050 — but the invoice total 1048.99 ceils to 1049. Financiero
        // rejects the voucher unless the breakdown's whole-peso totals are
        // reconciled (last detail absorbs the drift) to sum exactly to the
        // once-ceiled paid amount, the same technique
        // FinancieroPropertyTaxLiquidation uses for its per-year totals.
        Http::fake(['*' => Http::response(['ok' => true])]);

        $property = PropertyFactory::new()->create();
        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => '1048.99',
            'years' => [2024, 2025],
            'due_date' => now()->addMonth(),
        ]);
        $payment = ElectronicPayment::create([
            'status' => 'succeeded',
            'amount' => '1048.99',
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);

        foreach (['524.50', '524.49'] as $index => $total) {
            $assessment = Assessment::forceCreate([
                'fiscal_year' => 2024 + $index, 'total_value' => $total, 'total' => $total, 'record_id' => $record->id, 'statute_id' => $statute->id,
            ]);
            AssessmentDetail::forceCreate([
                'type' => 'property', 'value' => $total, 'net_value' => $total, 'total' => $total, 'assessment_id' => $assessment->id,
            ]);
            $invoice->assessments()->attach($assessment);
        }

        $this->send($payment->fresh());

        Http::assertSent(function ($request) {
            $detailTotals = collect($request['assessments'])->flatMap(fn (array $a) => $a['details'])->pluck('total');

            return $request['amount'] === '1049'
                && $detailTotals->sum() === 1049
                && $detailTotals->all() === ['525', '524'];
        });
    }

    public function test_posting_records_a_successful_post_on_the_payment(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);
        $payment = $this->succeededInvoicePayment();

        app(FinancieroPostingRecorder::class)->queue($payment, FinancieroPostingOperation::VOUCHER);

        $entry = collect($payment->fresh()->service_data)->firstWhere('action', ElectronicPaymentVoucherHandler::SERVICE_DATA_ACTION);
        $this->assertTrue($entry['data']['posted']);
    }

    public function test_posting_records_a_failure_without_failing_a_synchronous_caller(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);
        $payment = $this->succeededInvoicePayment();

        app(FinancieroPostingRecorder::class)->queue($payment, FinancieroPostingOperation::VOUCHER);

        $entry = collect($payment->fresh()->service_data)->firstWhere('action', ElectronicPaymentVoucherHandler::SERVICE_DATA_ACTION);
        $this->assertFalse($entry['data']['posted']);
        $this->assertNotEmpty($entry['data']['error']);
    }

    public function test_posting_skips_a_payment_that_is_no_longer_succeeded(): void
    {
        Http::fake();
        $payment = $this->succeededInvoicePayment();
        $payment->forceFill(['status' => TransactionStatus::CANCELLED])->save();

        app(FinancieroPostingRecorder::class)->queue($payment, FinancieroPostingOperation::VOUCHER);

        Http::assertNothingSent();
    }

    public function test_posts_an_ica_installment_and_keeps_the_receipt_id(): void
    {
        Http::fake(['*/ica-electronic-payment-voucher' => Http::response(['ok' => true, 'already_processed' => false, 'id_recibos' => 48136])]);

        $ica = IcaPayment::factory()->create(['financiero_liquidation_id' => 700001, 'installment' => 2, 'installments' => 3, 'amount' => 400000]);
        $payment = ElectronicPayment::create([
            'status' => 'succeeded',
            'provider' => 'ecollect',
            'amount' => 400000,
            'currency' => 'COP',
            'payable_id' => $ica->id,
            'payable_type' => (new IcaPayment)->getMorphClass(),
        ]);

        app(FinancieroPostingRecorder::class)->queue($payment, FinancieroPostingOperation::VOUCHER);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'ica-electronic-payment-voucher')
            && $request['electronic_payment_id'] === $payment->id
            && $request['id_industria'] === 700001
            && $request['installment'] === 2
            && $request['amount'] === '400000'
            && array_key_exists('debit_account', $request->data()));
        $this->assertSame(48136, $ica->fresh()->financiero_receipt_id);
    }

    public function test_the_ica_voucher_debits_the_account_of_the_entity_settings(): void
    {
        $this->updateEntitySettings(['bank_account' => '111006']);
        $payment = ElectronicPayment::create([
            'status' => 'succeeded',
            'amount' => 1000000,
            'currency' => 'COP',
            'payable_id' => ($ica = IcaPayment::factory()->create())->id,
            'payable_type' => $ica->getMorphClass(),
        ]);

        $this->assertSame('111006', app(FinancieroElectronicPaymentVoucher::class)->voucher($payment)->debitAccount);
    }

    public function test_the_voucher_carries_the_local_day_of_the_payment(): void
    {
        $payment = $this->succeededInvoicePayment();

        // 23:30 of 31 December in Bogotá, already next year in UTC.
        $payment->forceFill(['processed_at' => '2027-01-01 04:30:00'])->save();
        $this->assertSame('2026-12-31', app(FinancieroElectronicPaymentVoucher::class)->voucher($payment->fresh())->paidOn);

        $ica = IcaPayment::factory()->create();
        $payment->forceFill(['payable_id' => $ica->id, 'payable_type' => $ica->getMorphClass()])->save();
        $this->assertSame('2026-12-31', app(FinancieroElectronicPaymentVoucher::class)->voucher($payment->fresh())->paidOn);

        $payment->forceFill(['processed_at' => null, 'created_at' => '2026-10-02 03:00:00'])->save();
        $this->assertSame('2026-10-01', app(FinancieroElectronicPaymentVoucher::class)->voucher($payment->fresh())->paidOn);
    }

    private function send(ElectronicPayment $payment): void
    {
        $answer = app(FinancieroApiClient::class)->send(app(FinancieroElectronicPaymentVoucher::class)->voucher($payment));

        $this->assertTrue($answer->isDone());
    }
}
