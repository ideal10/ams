<?php

namespace Tests\Office\Feature\Api\Financiero\Concerns;

use App\Models\FinancieroServicePrincipal;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\StatuteFactory;
use Laravel\Sanctum\Sanctum;

/**
 * Shared setup for the financiero bridge tests that authenticate as the
 * tenant's service principal and need a minimal billed property.
 */
trait MakesFinancieroFixtures
{
    protected FinancieroServicePrincipal $principal;

    protected function setUpPrincipal(): void
    {
        $this->principal = FinancieroServicePrincipalFactory::new()->create(['tenant_id' => $this->tenant->id]);
    }

    /**
     * @param  array<int, string>  $abilities
     */
    protected function actAsFinanciero(array $abilities): void
    {
        Sanctum::actingAs($this->principal, $abilities, 'financiero_service');
    }

    protected function makeInvoice(int $consecutive = 1, float $amount = 1000): Invoice
    {
        return Invoice::create([
            'property_id' => PropertyFactory::new()->create()->id,
            'consecutive' => $consecutive,
            'amount' => $amount,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);
    }

    protected function makeAccountStatementWithAssessment(float $total = 1000): AccountStatement
    {
        $property = PropertyFactory::new()->create();
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);
        $statute = StatuteFactory::new()->create();

        $assessment = Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => $total,
            'total' => $total,
            'record_id' => $record->id,
            'statute_id' => $statute->id,
        ]);

        AssessmentDetail::forceCreate(['type' => 'property', 'value' => $total, 'net_value' => $total, 'total' => $total, 'assessment_id' => $assessment->id]);

        $accountStatement = AccountStatement::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'years' => [2024],
            'valid_before' => now()->addDays(30),
        ]);
        $accountStatement->assessments()->attach($assessment);

        return $accountStatement;
    }

    /**
     * An invoice billing two fiscal years of property `cadastralCode` with
     * one main owner: 2023 owes property tax 800 (after a 200 incentive
     * discount), 2024 owes fire department 300 + interest 100 − 40 and
     * street lighting 150; total 1310 plus any administrative charge.
     */
    protected function makeBilledInvoice(int $consecutive = 7, int $administrativeCharge = 0, string $cadastralCode = '01-02-03'): Invoice
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2024, 'identification_number' => '900123', 'name' => 'Ana Pérez', 'order' => '001', 'is_main' => true])
            ->create(['cadastral_code' => $cadastralCode]);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2023]);

        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => $consecutive,
            'amount' => 1310 + $administrativeCharge,
            'administrative_charge' => $administrativeCharge ?: null,
            'years' => [2023, 2024],
            'due_date' => now()->addMonth(),
        ]);

        foreach ([2023, 2024] as $year) {
            $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $year, 'appraisal_value' => 100000, 'address' => 'Calle '.$year]);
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
