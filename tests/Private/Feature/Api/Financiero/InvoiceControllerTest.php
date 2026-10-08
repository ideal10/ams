<?php

namespace Tests\Private\Feature\Api\Financiero;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class InvoiceControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    public function test_destroy_annuls_the_invoice_identified_by_its_consecutive(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeInvoice(consecutive: 41);

        $this->deleteJson(route('private.api.financiero.property-tax.invoices.destroy', 41))
            ->assertOk()
            ->assertJsonStructure(['deleted_at']);

        $this->assertSoftDeleted('property_tax_invoices', ['id' => $invoice->id]);
    }

    public function test_destroy_is_idempotent(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->makeInvoice(consecutive: 41);

        $first = $this->deleteJson(route('private.api.financiero.property-tax.invoices.destroy', 41))->assertOk();
        $second = $this->deleteJson(route('private.api.financiero.property-tax.invoices.destroy', 41))->assertOk();

        $this->assertNotNull($first->json('deleted_at'));
        $this->assertSame($first->json('deleted_at'), $second->json('deleted_at'));
    }

    public function test_destroy_requires_the_write_ability(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $invoice = $this->makeInvoice(consecutive: 41);

        $this->deleteJson(route('private.api.financiero.property-tax.invoices.destroy', 41))->assertForbidden();

        $this->assertNull($invoice->fresh()->deleted_at);
    }

    public function test_destroy_returns_not_found_for_an_unknown_consecutive(): void
    {
        $this->actAsFinanciero(['property-tax:write']);

        $this->deleteJson(route('private.api.financiero.property-tax.invoices.destroy', 999))->assertNotFound();
    }
}
