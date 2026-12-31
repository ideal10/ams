<?php

namespace Tests\Office\Unit;

use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Tests\TenantTestCase;

class FinancieroPropertyTaxLiquidationTest extends TenantTestCase
{
    public function test_payload_is_keyed_by_the_consecutive_and_splits_each_year_by_concept(): void
    {
        $invoice = $this->invoiceWithTwoYears(administrativeCharge: 500);

        $payload = app(FinancieroPropertyTaxLiquidation::class)->message($invoice, revision: 1)->body();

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

        $years = app(FinancieroPropertyTaxLiquidation::class)->message($invoice, revision: 1)->body()['years'];

        $this->assertSame('500', $years[1]['administrative_charge']);
        $this->assertSame('1810', number_format(array_sum(array_column($years, 'total')), 0, '.', ''));
    }

    public function test_an_authorized_invoice_is_copied_like_a_regular_one(): void
    {
        $body = app(FinancieroPropertyTaxLiquidation::class)->message($this->authorizedInvoiceWithTwoYears(), revision: 3)->body();

        $this->assertSame(['authorized_invoice', 7, 3, 'S', '1310'], [$body['document_type'], $body['consecutive'], $body['revision'], $body['state'], $body['total']]);
        $this->assertCount(2, $body['years']);
    }

    public function test_an_invoice_of_a_deleted_property_without_its_own_years_is_still_copied(): void
    {
        $invoice = $this->invoiceWithTwoYears();
        $invoice->forceFill(['years' => []])->saveQuietly();
        $invoice->property->delete();

        $body = app(FinancieroPropertyTaxLiquidation::class)->message($invoice->fresh(), revision: 1)->body();

        $this->assertSame(['01-02-03', '900123', 1, 1], [$body['cadastral_code'], $body['payer_identification'], $body['owner_order'], $body['owner_total']]);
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

    public function test_amounts_go_out_in_whole_pesos_that_add_up(): void
    {
        $invoice = $this->invoiceWithTwoYears();
        $invoice->assessments->last()->details()->where('type', 'street_lighting')->update(['net_value' => '150.60', 'total' => '150.60']);
        $invoice->forceFill(['amount' => '1310.60'])->save();

        $payload = app(FinancieroPropertyTaxLiquidation::class)->message($invoice->fresh(), revision: 1)->body();

        $this->assertSame('1311', $payload['total']);
        $this->assertSame(['800', '511'], array_column($payload['years'], 'total'));
        $this->assertSame('151', $payload['years'][1]['street_lighting']);
    }

    public function test_an_open_invoice_whose_years_do_not_add_up_is_refused_and_a_closed_one_still_goes_out(): void
    {
        $service = app(FinancieroPropertyTaxLiquidation::class);
        $invoice = $this->invoiceWithTwoYears();
        $invoice->forceFill(['amount' => 1500])->save();

        try {
            $service->message($invoice, revision: 1);
            $this->fail('An open invoice went out with years that do not add up.');
        } catch (BridgeException $exception) {
            $this->assertSame('data.amount_mismatch', $exception->answer->code);
        }

        $invoice->annul();
        $payload = $service->message($invoice->fresh(), revision: 2)->body();

        $this->assertSame(['N', '1500', ['800', '700']], [$payload['state'], $payload['total'], array_column($payload['years'], 'total')]);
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
