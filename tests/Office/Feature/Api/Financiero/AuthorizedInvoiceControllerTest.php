<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\StatuteFactory;
use Illuminate\Support\Facades\Queue;
use Tests\Office\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class AuthorizedInvoiceControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    public function test_store_authorizes_an_invoice_from_an_account_statement(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $accountStatement = $this->makeAccountStatementWithAssessment(1000);

        $response = $this->postJson(route('office.api.financiero.property-tax.authorized-invoices.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
        ]);

        $response->assertCreated()->assertJsonPath('consecutive', 1);
        $this->assertSame(1, AuthorizedInvoice::count());
    }

    /**
     * Financiero's local agreement abono: the years a payment settles become a
     * paid authorized invoice of the agreement's statement, and reversing the
     * payment owes them again and frees them for a later payment.
     */
    public function test_a_local_agreement_payment_settles_and_reverses_only_the_years_it_names(): void
    {
        Queue::fake();
        $this->actAsFinanciero(['property-tax:write', 'property-tax:read']);

        $property = PropertyFactory::new()->create();
        $statute = StatuteFactory::new()->create();
        $accountStatement = AccountStatement::create([
            'property_id' => $property->id,
            'consecutive' => 41,
            'years' => [2022, 2023, 2024],
            'valid_before' => now()->addDays(30),
        ]);

        $records = [];
        $assessmentIds = [];
        foreach ([2022, 2023, 2024] as $year) {
            $records[$year] = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $year, 'paid_at' => null]);
            $assessment = Assessment::forceCreate([
                'fiscal_year' => $year, 'total_value' => 500, 'total' => 500, 'record_id' => $records[$year]->id, 'statute_id' => $statute->id,
            ]);
            AssessmentDetail::forceCreate(['type' => 'property', 'value' => 500, 'net_value' => 500, 'total' => 500, 'assessment_id' => $assessment->id]);
            $accountStatement->assessments()->attach($assessment);
            $assessmentIds[$year] = $assessment->id;
        }

        $settle = fn () => $this->postJson(route('office.api.financiero.property-tax.authorized-invoices.store'), [
            'account_statement_consecutive' => 41,
            'assessment_ids' => [$assessmentIds[2022], $assessmentIds[2023]],
        ])->assertCreated()->json('consecutive');

        $consecutive = $settle();
        $this->postJson(route('office.api.financiero.property-tax.payment-receipts.store'), [
            'authorized_invoice_consecutive' => $consecutive,
            'amount' => '1000.00',
            'financiero_receipt_number' => 3301,
        ])->assertCreated();

        $this->assertEquals([2022, 2023], AuthorizedInvoice::where('consecutive', $consecutive)->sole()->years);
        $this->assertNotNull($records[2022]->fresh()->paid_at);
        $this->assertNotNull($records[2023]->fresh()->paid_at);
        $this->assertNull($records[2024]->fresh()->paid_at);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => $job->posting->idempotency_key === "invoice:{$consecutive}:sync:1");

        $this->getJson(route('office.api.financiero.property-tax.documents.show', $consecutive))
            ->assertOk()
            ->assertJsonPath('state', 'paid')
            ->assertJsonPath('cadastral_code', $property->cadastral_code)
            ->assertJsonPath('years.*.fiscal_year', [2022, 2023]);

        $this->deleteJson(route('office.api.financiero.property-tax.payment-receipts.destroy_for_invoice', $consecutive))->assertOk();
        $this->deleteJson(route('office.api.financiero.property-tax.invoices.destroy', $consecutive))->assertOk();

        $this->assertNull($records[2022]->fresh()->paid_at);
        $this->assertNull($records[2023]->fresh()->paid_at);
        $this->getJson(route('office.api.financiero.property-tax.documents.show', $consecutive))->assertJsonPath('state', 'annulled');

        // The annulled invoice does not block the same years on the next payment.
        $this->assertNotSame($consecutive, $settle());
    }

    public function test_store_rejects_an_unknown_account_statement_and_a_missing_write_ability(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->postJson(route('office.api.financiero.property-tax.authorized-invoices.store'), ['account_statement_consecutive' => 99])
            ->assertUnprocessable();

        $this->actAsFinanciero(['property-tax:read']);
        $this->postJson(route('office.api.financiero.property-tax.authorized-invoices.store'), ['account_statement_consecutive' => 1])
            ->assertForbidden();
    }
}
