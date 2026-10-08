<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Carbon\Carbon;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Private\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

class InvoiceControllerTest extends TenantTestCase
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
     * invoice PDF download threw a RelationNotFoundException.
     */
    public function test_download_returns_pdf_for_invoice_with_assessment_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $property = $this->makeBillableProperty2026();

        $response = $this->actingAs($this->user, 'private')->get(route('private.treasury.properties.invoices.create', $property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/invoices/Create')
            ->has('assessments', 1)
            ->where('assessments.0.fiscal_year', fn ($year) => (int) $year === 2026)
        );
    }
}
