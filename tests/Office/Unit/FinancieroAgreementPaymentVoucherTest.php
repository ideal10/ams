<?php

namespace Tests\Office\Unit;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Financiero\Treasury\FinancieroAgreementPaymentVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class FinancieroAgreementPaymentVoucherTest extends TenantTestCase
{
    private Agreement $agreement;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        $this->actingAs(OfficeUserFactory::new()->create(['identification_number' => '1010']), 'office');

        $property = PropertyFactory::new()->create(['cadastral_code' => '01-02-03']);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2023]);

        $this->agreement = Agreement::create([
            'property_id' => $property->id,
            'consecutive' => 7,
            'total_amount' => 1500,
            'years' => [2023, 2024],
            'agreed_at' => now(),
        ]);

        foreach ([2023 => 500, 2024 => 1000] as $year => $total) {
            $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $year]);
            $assessment = Assessment::forceCreate([
                'fiscal_year' => $year, 'total_value' => $total, 'total' => $total, 'record_id' => $record->id, 'statute_id' => $statute->id,
            ]);
            AssessmentDetail::forceCreate([
                'type' => 'property', 'value' => $total, 'net_value' => $total, 'total' => $total, 'assessment_id' => $assessment->id,
            ]);
            $this->agreement->assessments()->attach($assessment);
        }

        $this->agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 600]);
        $this->agreement->installments()->create(['number' => 2, 'due_date' => now()->addMonths(2), 'amount' => 900]);
    }

    public function test_covered_years_are_settled_oldest_first(): void
    {
        $this->assertSame([], $this->agreement->coveredYears(MoneyFactory::fromDecimalString('499')));
        $this->assertSame([2023], $this->agreement->coveredYears(MoneyFactory::fromDecimalString('500')));
        $this->assertSame([2023], $this->agreement->coveredYears(MoneyFactory::fromDecimalString('1499')));
        $this->assertSame([2023, 2024], $this->agreement->coveredYears(MoneyFactory::fromDecimalString('1500')));
    }

    public function test_each_payment_settles_only_the_years_it_newly_covers(): void
    {
        $installments = $this->agreement->installments()->orderBy('number')->get();

        $first = AgreementPayment::record($this->agreement, [$installments[0]->id => 600], syncToFinanciero: false);
        $second = AgreementPayment::record($this->agreement, [$installments[1]->id => 900], syncToFinanciero: false);

        $this->assertSame([2023], $first->settled_years);
        $this->assertSame([2024], $second->settled_years);

        $second->reverse();
        $third = AgreementPayment::record($this->agreement, [$installments[1]->id => 900], syncToFinanciero: false);

        $this->assertSame([2024], $third->settled_years);
    }

    public function test_posts_the_collection_and_only_the_settled_years(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [41]])]);
        $this->updateEntitySettings(['bank_account' => '111005']);
        $installments = $this->agreement->installments()->orderBy('number')->get();

        $payment = AgreementPayment::record($this->agreement, [$installments[0]->id => 600], details: ['payment_method' => 'bank', 'paid_on' => '2026-10-21']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'agreement-payment-voucher')
            && $request['payment_consecutive'] === $payment->consecutive
            && $request['agreement_consecutive'] === 7
            && $request['user_document'] === '1010'
            && $request['cadastral_code'] === '01-02-03'
            && $request['amount'] === '600'
            && $request['paid_on'] === '2026-10-21'
            && $request['payment_method'] === 'bank'
            && $request['debit_account'] === '111005'
            && str_contains($request['concept'], 'Abono Nro.')
            && count($request['settled_assessments']) === 1
            && (int) $request['settled_assessments'][0]['fiscal_year'] === 2023);

        $this->assertNotNull($payment->fresh()->financiero_synced_at);
        $this->assertNull($payment->fresh()->financiero_sync_error);
    }

    public function test_the_job_stores_the_receipts_financiero_returns(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [41]])]);
        $installments = $this->agreement->installments()->orderBy('number')->get();

        $payment = AgreementPayment::record($this->agreement, [$installments[0]->id => 600]);

        $this->assertSame([41], $payment->fresh()->financiero_receipt_ids);
    }

    public function test_a_failed_post_is_recorded_on_the_payment_without_breaking_the_caller(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);
        $installments = $this->agreement->installments()->orderBy('number')->get();

        $payment = AgreementPayment::record($this->agreement, [$installments[0]->id => 600]);

        $this->assertNull($payment->fresh()->financiero_synced_at);
        $this->assertNotNull($payment->fresh()->financiero_sync_error);
    }

    public function test_reversal_clears_the_receipts_and_is_posted_once_synced(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [41], 'already_reversed' => false])]);
        $installments = $this->agreement->installments()->orderBy('number')->get();
        $payment = AgreementPayment::record($this->agreement, [$installments[0]->id => 600]);

        $payment->fresh()->reverse();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'agreement-payment-voucher-reversal')
            && $request['user_document'] === '1010'
            && $request['payment_consecutive'] === $payment->consecutive);
        $this->assertNull($payment->fresh()->financiero_receipt_ids);
    }

    public function test_a_payment_reversed_before_its_post_ran_is_never_posted(): void
    {
        Http::fake();
        $installments = $this->agreement->installments()->orderBy('number')->get();
        $payment = AgreementPayment::record($this->agreement, [$installments[0]->id => 600], syncToFinanciero: false);
        $payment->reverse();
        FinancieroPosting::query()->delete();

        $posting = app(FinancieroPostingRecorder::class)->queue($payment, FinancieroPostingOperation::VOUCHER);

        Http::assertNothingSent();
        $this->assertSame(FinancieroPostingStatus::SKIPPED, $posting->fresh()->status);
    }

    public function test_the_message_says_where_the_agreement_stands_after_the_payment(): void
    {
        $installments = $this->agreement->installments()->orderBy('number')->get();
        $first = AgreementPayment::record($this->agreement, [$installments[0]->id => 600], syncToFinanciero: false);
        $reversed = AgreementPayment::record($this->agreement, [$installments[1]->id => 100], syncToFinanciero: false);
        $reversed->reverse();
        $last = AgreementPayment::record($this->agreement, [$installments[1]->id => 900], syncToFinanciero: false);

        $voucher = app(FinancieroAgreementPaymentVoucher::class);

        // As of each payment, whatever came after it.
        $this->assertSame(['total' => '1500', 'paid_to_date' => '600', 'settled_to_date' => '500', 'is_final' => false], $voucher->voucher($first->fresh())->agreement);
        $this->assertSame(['total' => '1500', 'paid_to_date' => '1500', 'settled_to_date' => '1500', 'is_final' => true], $voucher->voucher($last->fresh())->agreement);
    }
}
