<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class AuthorizedInvoiceControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    public function test_store_authorizes_an_invoice_from_an_account_statement(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $accountStatement = $this->makeAccountStatementWithAssessment(1000);

        $response = $this->postJson(route('private.api.financiero.property-tax.authorized-invoices.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
        ]);

        $response->assertCreated()->assertJsonPath('consecutive', 1);
        $this->assertSame(1, AuthorizedInvoice::count());
    }

    public function test_store_rejects_an_unknown_account_statement_and_a_missing_write_ability(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->postJson(route('private.api.financiero.property-tax.authorized-invoices.store'), ['account_statement_consecutive' => 99])
            ->assertUnprocessable();

        $this->actAsFinanciero(['property-tax:read']);
        $this->postJson(route('private.api.financiero.property-tax.authorized-invoices.store'), ['account_statement_consecutive' => 1])
            ->assertForbidden();
    }
}
