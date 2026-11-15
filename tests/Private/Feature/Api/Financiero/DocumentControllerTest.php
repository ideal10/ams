<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Support\Carbon;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class DocumentControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    public function test_show_returns_the_invoice_with_its_payer_and_the_years_the_mirror_writes(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $this->makeBilledInvoice(consecutive: 7, administrativeCharge: 500);

        $response = $this->getJson(route('private.api.financiero.property-tax.documents.show', 7));

        $response->assertOk()
            ->assertJsonPath('document_type', 'invoice')
            ->assertJsonPath('state', 'open')
            ->assertJsonPath('amount', '1810')
            ->assertJsonPath('cadastral_code', '01-02-03')
            ->assertJsonPath('concept', 'Años Liquidados: 2023 2024')
            ->assertJsonPath('address', 'Calle 2024')
            ->assertJsonPath('payer.identification_number', '900123')
            ->assertJsonPath('payer.name', 'Ana Pérez')
            ->assertJsonPath('payer.owner_total', 1)
            ->assertJsonPath('years.0.fiscal_year', 2023)
            ->assertJsonPath('years.0.property', '800')
            ->assertJsonPath('years.0.incentive_discount', '200')
            ->assertJsonPath('years.1.fire_department_interest', '100')
            ->assertJsonPath('years.1.fire_department_interest_discount', '40')
            ->assertJsonPath('years.1.administrative_charge', '500')
            ->assertJsonPath('years.1.total', '1010');
    }

    public function test_show_finds_authorized_invoices_in_the_shared_series_and_gives_the_neighbours(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $this->makeBilledInvoice(consecutive: 7);
        AuthorizedInvoice::create([
            'property_id' => PropertyFactory::new()->create()->id,
            'consecutive' => 9,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);

        $this->getJson(route('private.api.financiero.property-tax.documents.show', 9))
            ->assertOk()
            ->assertJsonPath('document_type', 'authorized_invoice')
            ->assertJsonPath('previous_consecutive', 7)
            ->assertJsonPath('next_consecutive', null);

        $this->getJson(route('private.api.financiero.property-tax.documents.show', 7))
            ->assertJsonPath('next_consecutive', 9);
    }

    public function test_an_annulled_invoice_is_still_found_as_annulled(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $this->makeBilledInvoice(consecutive: 7)->delete();

        $this->getJson(route('private.api.financiero.property-tax.documents.show', 7))
            ->assertOk()
            ->assertJsonPath('state', 'annulled');
    }

    public function test_show_needs_the_read_ability_and_an_existing_document(): void
    {
        $this->makeBilledInvoice(consecutive: 7);

        $this->actAsFinanciero([]);
        $this->getJson(route('private.api.financiero.property-tax.documents.show', 7))->assertForbidden();

        $this->actAsFinanciero(['property-tax:read']);
        $this->getJson(route('private.api.financiero.property-tax.documents.show', 8))->assertNotFound();
    }

    public function test_lookup_returns_the_known_documents_and_lists_the_missing_ones(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $this->makeBilledInvoice(consecutive: 7);
        $this->makeBilledInvoice(consecutive: 8, cadastralCode: '00-01-01');

        $this->postJson(route('private.api.financiero.property-tax.documents.lookup'), ['consecutives' => [8, 7, 99, 7]])
            ->assertOk()
            ->assertJsonPath('data.0.consecutive', 7)
            ->assertJsonPath('data.1.cadastral_code', '00-01-01')
            ->assertJsonPath('missing', [99]);
    }

    public function test_index_lists_documents_by_issue_date_and_state(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        Carbon::setTestNow('2026-03-01 10:00');
        $this->makeBilledInvoice(consecutive: 7, cadastralCode: 'A')->update(['paid_at' => now()]);
        $this->makeBilledInvoice(consecutive: 8, cadastralCode: 'B');
        Carbon::setTestNow('2026-04-01 10:00');
        $this->makeBilledInvoice(consecutive: 9, cadastralCode: 'C')->update(['paid_at' => now()]);
        Carbon::setTestNow();

        $response = $this->getJson(route('private.api.financiero.property-tax.documents.index', [
            'issued_from' => '2026-03-01', 'issued_to' => '2026-03-31', 'state' => 'paid',
        ]));

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.consecutive', 7);
    }

    public function test_index_lists_a_propertys_documents_and_pages_with_a_cursor(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $this->makeBilledInvoice(consecutive: 7, cadastralCode: 'A');
        $this->makeBilledInvoice(consecutive: 8, cadastralCode: 'B');

        $first = $this->getJson(route('private.api.financiero.property-tax.documents.index', ['cadastral_code' => 'A', 'per_page' => 1]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.consecutive', 7);

        $this->assertNull($first->json('next_cursor'));
    }
}
