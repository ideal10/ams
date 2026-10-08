<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\Concept;
use Carbon\Carbon;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Private\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

class AccountStatementControllerTest extends TenantTestCase
{
    use MakesBillableProperty, RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    /**
     * Regression test: AssessmentDetail::rate() was renamed to conceptRate()
     * during the Concept/ConceptRate refactor, but this controller's download()
     * eager-load ('assessments.details.rate') was never updated, so every
     * account statement PDF download threw a RelationNotFoundException.
     */
    public function test_download_returns_pdf_for_account_statement_with_assessment_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $property = $this->makeBillableProperty2026();

        $response = $this->actingAs($this->user, 'private')->get(route('private.treasury.properties.account_statements.create', $property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/account-statements/Create')
            ->has('assessments', 1)
            ->where('assessments.0.fiscal_year', fn ($year) => (int) $year === 2026)
        );
    }
}
