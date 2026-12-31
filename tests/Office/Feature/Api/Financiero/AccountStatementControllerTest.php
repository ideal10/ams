<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\ConceptFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\ConceptRateFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\StatuteFactory;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class AccountStatementControllerTest extends TenantTestCase
{
    private FinancieroServicePrincipal $principal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->principal = FinancieroServicePrincipalFactory::new()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    }

    /**
     * financiero's payment-agreement creation UI groups assessment amounts
     * by `type` client-side (property/fire_department/environmental/
     * street_lighting) instead of AMS renaming them to legacy field names,
     * so `assessments.details` must be present in this listing.
     */
    public function test_index_includes_assessment_details_for_the_frontend_to_group_by_type(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $property = PropertyFactory::new()->create();
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);
        $statute = StatuteFactory::new()->create();
        $concept = ConceptFactory::new()->for($statute, 'statute')->create();
        $conceptRate = ConceptRateFactory::new()->for($concept)->create();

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
            'concept_rate_id' => $conceptRate->id,
            'assessment_id' => $assessment->id,
        ]);

        $accountStatement = AccountStatement::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'years' => [2024],
            'valid_before' => now()->addDays(30),
        ]);
        $accountStatement->assessments()->attach($assessment);

        $response = $this->getJson(route('office.api.financiero.property-tax.account-statements.index', [
            'unconverted' => true,
        ]));

        $response->assertOk();
        $response->assertJsonPath('0.assessments.0.details.0.type', 'property');
        $response->assertJsonPath('0.assessments.0.details.0.net_value', '1000');
    }

    /**
     * financiero's PredialAutorizadoController (create-authorized-invoice
     * screen) needs each AssessmentDetail to rebuild its `liquidacion.
     * vigencias` breakdown — show() must eager-load assessments.details the
     * same way index() already does.
     */
    public function test_show_includes_assessment_details_for_the_authorized_invoice_screen(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:read'], 'financiero_service');

        $property = PropertyFactory::new()->create();
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);
        $statute = StatuteFactory::new()->create();
        $concept = ConceptFactory::new()->for($statute, 'statute')->create();
        $conceptRate = ConceptRateFactory::new()->for($concept)->create();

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
            'concept_rate_id' => $conceptRate->id,
            'assessment_id' => $assessment->id,
        ]);

        $accountStatement = AccountStatement::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'years' => [2024],
            'valid_before' => now()->addDays(30),
        ]);
        $accountStatement->assessments()->attach($assessment);

        $response = $this->getJson(route('office.api.financiero.property-tax.account-statements.show', [
            'consecutive' => 1,
        ]));

        $response->assertOk();
        $response->assertJsonPath('assessments.0.details.0.type', 'property');
        $response->assertJsonPath('assessments.0.details.0.net_value', '1000');
        $response->assertJsonPath('property.cadastral_code', $property->cadastral_code);
        $response->assertJsonPath('assessments.0.record.id', $record->id);
        $response->assertJsonPath('year_amounts.0.property', '1000');
        $response->assertJsonPath('year_amounts.0.total', '1000');
        $response->assertJsonStructure(['property' => ['owners'], 'assessments' => [['record' => ['appraisal_value', 'rate_per_mille', 'hectares', 'address']]]]);
    }
}
