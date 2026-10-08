<?php

namespace Tests\Private\Feature\Api\Financiero\Concerns;

use App\Models\FinancieroServicePrincipal;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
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

        $accountStatement = AccountStatement::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'years' => [2024],
            'valid_before' => now()->addDays(30),
        ]);
        $accountStatement->assessments()->attach($assessment);

        return $accountStatement;
    }
}
