<?php

namespace Tests\Office\Unit;

use App\Office\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use App\Office\Services\Treasury\PaymentReconciliationService;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class FinancieroPropertyTaxLiquidationTest extends TenantTestCase
{
    public function test_payload_is_keyed_by_the_consecutive_and_splits_each_year_by_concept(): void
    {
        $invoice = $this->invoiceWithTwoYears(administrativeCharge: 500);

        $payload = app(FinancieroPropertyTaxLiquidation::class)->buildPayload($invoice);

        $this->assertSame(7, $payload['consecutive']);
        $this->assertSame('01-02-03', $payload['cadastral_code']);
        $this->assertSame('Años Liquidados: 2023 2024', $payload['concept']);
        $this->assertSame('1810', $payload['total']);
        $this->assertCount(2, $payload['years']);

        [$older, $latest] = $payload['years'];

        $this->assertSame(2023, $older['fiscal_year']);
        $this->assertSame('800', $older['property']);
        $this->assertSame('200', $older['incentive_discount']);
        $this->assertSame('0', $older['administrative_charge']);
        $this->assertSame('800', $older['total']);

        // Interest is sent gross, with its discount beside it: the cash desk subtracts it itself.
        $this->assertSame(2024, $latest['fiscal_year']);
        $this->assertSame('300', $latest['fire_department']);
        $this->assertSame('100', $latest['fire_department_interest']);
        $this->assertSame('40', $latest['fire_department_interest_discount']);
        $this->assertSame('150', $latest['street_lighting']);
    }

    public function test_the_administrative_charge_rides_on_the_latest_year_and_the_years_add_up_to_the_invoice_total(): void
    {
        $invoice = $this->invoiceWithTwoYears(administrativeCharge: 500);

        $years = app(FinancieroPropertyTaxLiquidation::class)->buildPayload($invoice)['years'];

        $this->assertSame('500', $years[1]['administrative_charge']);
        $this->assertSame('1810', number_format(array_sum(array_column($years, 'total')), 0, '.', ''));
    }

    public function test_upsert_posts_to_the_liquidation_endpoint(): void
    {
        Http::fake();

        app(FinancieroPropertyTaxLiquidation::class)->upsert($this->invoiceWithTwoYears());

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/property-tax-liquidations')
            && $request['consecutive'] === 7);
    }

    public function test_set_state_posts_the_consecutive_and_state(): void
    {
        Http::fake();

        app(FinancieroPropertyTaxLiquidation::class)->setState($this->invoiceWithTwoYears(), FinancieroPropertyTaxLiquidation::STATE_PAID);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/property-tax-liquidation-state')
            && $request['consecutive'] === 7
            && $request['state'] === 'P');
    }

    public function test_the_state_follows_the_invoice(): void
    {
        $service = app(FinancieroPropertyTaxLiquidation::class);
        $invoice = $this->invoiceWithTwoYears();

        $this->assertSame('S', $service->stateFor($invoice));

        $invoice->forceFill(['paid_at' => now()])->save();
        $this->assertSame('P', $service->stateFor($invoice));

        $invoice->forceFill(['paid_at' => null])->save();
        $invoice->annul();
        $this->assertSame('N', $service->stateFor($invoice));
    }

    public function test_throws_when_financiero_rejects_the_call(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);

        $this->expectException(RequestException::class);

        app(FinancieroPropertyTaxLiquidation::class)->upsert($this->invoiceWithTwoYears());
    }

    public function test_the_job_upserts_then_sets_the_state_the_invoice_is_in(): void
    {
        Http::fake();
        $invoice = $this->invoiceWithTwoYears();
        $invoice->forceFill(['paid_at' => now()])->save();

        SyncPropertyTaxLiquidation::dispatchSync($invoice->consecutive);

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/property-tax-liquidations'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/property-tax-liquidation-state') && $request['state'] === 'P');
    }

    public function test_the_job_logs_and_does_not_retry_a_permanent_financiero_rejection(): void
    {
        Http::fake(['*/property-tax-liquidations' => Http::response(['error' => 'Missing field: payer_identification'], 422)]);
        Log::spy();

        $invoice = $this->invoiceWithTwoYears();

        SyncPropertyTaxLiquidation::dispatchSync($invoice->consecutive);

        Http::assertSentCount(1);
        Log::shouldHaveReceived('warning')->once();
        Log::shouldNotHaveReceived('error');
    }

    public function test_the_job_annuls_an_annulled_invoice(): void
    {
        Http::fake();
        $invoice = $this->invoiceWithTwoYears();
        $invoice->annul();

        SyncPropertyTaxLiquidation::dispatchSync($invoice->consecutive);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/property-tax-liquidation-state') && $request['state'] === 'N');
    }

    public function test_the_job_annuls_a_force_deleted_invoice_and_ignores_a_liquidation_that_was_never_sent(): void
    {
        Http::fake(['*' => Http::response(['error' => 'No liquidation 7.'], 404)]);
        $invoice = $this->invoiceWithTwoYears();
        $consecutive = $invoice->consecutive;
        $invoice->forceDelete();

        SyncPropertyTaxLiquidation::dispatchSync($consecutive);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/property-tax-liquidation-state') && $request['state'] === 'N');
    }

    public function test_marking_an_invoice_paid_or_unpaid_syncs_its_liquidation(): void
    {
        Queue::fake();
        $invoice = $this->invoiceWithTwoYears();

        app(PaymentReconciliationService::class)->markPaid($invoice);
        app(PaymentReconciliationService::class)->markUnpaid($invoice);

        Queue::assertPushed(SyncPropertyTaxLiquidation::class, 2);
    }

    public function test_marking_an_authorized_invoice_paid_or_unpaid_syncs_its_liquidation(): void
    {
        Queue::fake();
        $authorized = $this->authorizedInvoiceWithTwoYears();

        app(PaymentReconciliationService::class)->markPaid($authorized);
        app(PaymentReconciliationService::class)->markUnpaid($authorized);

        Queue::assertPushed(SyncPropertyTaxLiquidation::class, 2);
    }

    public function test_the_job_mirrors_an_authorized_invoice_like_a_regular_one(): void
    {
        Http::fake();
        $authorized = $this->authorizedInvoiceWithTwoYears();

        SyncPropertyTaxLiquidation::dispatchSync($authorized->consecutive);

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/property-tax-liquidations')
            && $request['consecutive'] === 7
            && $request['total'] === '1310'
            && count($request['years']) === 2);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/property-tax-liquidation-state') && $request['state'] === 'S');
    }

    public function test_the_job_annuls_an_annulled_authorized_invoice(): void
    {
        Http::fake();
        $authorized = $this->authorizedInvoiceWithTwoYears();
        $authorized->annul();

        SyncPropertyTaxLiquidation::dispatchSync($authorized->consecutive);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/property-tax-liquidation-state') && $request['state'] === 'N');
    }

    public function test_amounts_are_rounded_up_to_whole_pesos_and_the_latest_year_absorbs_the_drift(): void
    {
        $invoice = $this->invoiceWithTwoYears();
        $invoice->forceFill(['amount' => '1310.60'])->save();

        $payload = app(FinancieroPropertyTaxLiquidation::class)->buildPayload($invoice->refresh());

        $this->assertSame('1311', $payload['total']);
        $this->assertSame('1311', number_format(array_sum(array_column($payload['years'], 'total')), 0, '.', ''));
        $this->assertSame('800', $payload['years'][0]['total']);
        $this->assertSame('511', $payload['years'][1]['total']);
    }

    /**
     * The same invoice as invoiceWithTwoYears(), authorized: its assessments
     * moved onto an AuthorizedInvoice holding the same consecutive.
     */
    private function authorizedInvoiceWithTwoYears(): AuthorizedInvoice
    {
        $invoice = $this->invoiceWithTwoYears();
        $assessments = $invoice->assessments;
        $invoice->assessments()->detach();
        $invoice->forceDelete();

        $authorized = AuthorizedInvoice::create([
            'property_id' => $invoice->property_id,
            'consecutive' => 7,
            'amount' => 1310,
            'years' => [2023, 2024],
            'due_date' => now()->addMonth(),
        ]);
        $authorized->assessments()->attach($assessments);

        return $authorized->refresh();
    }

    private function invoiceWithTwoYears(int $administrativeCharge = 0): Invoice
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2024, 'identification_number' => '900123', 'order' => '1', 'is_main' => true])
            ->create(['cadastral_code' => '01-02-03']);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2023]);

        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => 7,
            'amount' => 1310 + $administrativeCharge,
            'administrative_charge' => $administrativeCharge ?: null,
            'years' => [2023, 2024],
            'due_date' => now()->addMonth(),
        ]);

        foreach ([2023, 2024] as $year) {
            $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $year, 'appraisal_value' => 100000]);
            $assessment = Assessment::forceCreate([
                'fiscal_year' => $year, 'total_value' => 0, 'total' => 0, 'record_id' => $record->id, 'statute_id' => $statute->id,
            ]);

            $details = $year === 2023
                ? [['property', 1000, 200, 800, 0, 0, 800]]
                : [['fire_department', 300, 0, 300, 100, 40, 360], ['street_lighting', 150, 0, 150, 0, 0, 150]];

            foreach ($details as [$type, $value, $incentive, $net, $interest, $interestDiscount, $total]) {
                AssessmentDetail::forceCreate([
                    'type' => $type, 'value' => $value, 'incentive_discount' => $incentive, 'net_value' => $net,
                    'interest' => $interest, 'interest_discount' => $interestDiscount, 'total' => $total,
                    'assessment_id' => $assessment->id,
                ]);
            }

            $invoice->assessments()->attach($assessment);
        }

        return $invoice->refresh();
    }
}
