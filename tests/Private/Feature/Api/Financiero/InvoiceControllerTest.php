<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Private\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Support\Facades\Queue;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class InvoiceControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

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

    public function test_destroy_annuls_an_authorized_invoice_identified_by_its_consecutive(): void
    {
        Queue::fake();
        $this->actAsFinanciero(['property-tax:write']);
        $authorized = AuthorizedInvoice::create([
            'property_id' => PropertyFactory::new()->create()->id,
            'consecutive' => 42,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);

        $this->deleteJson(route('private.api.financiero.property-tax.invoices.destroy', 42))->assertOk();

        $this->assertSoftDeleted('property_tax_authorized_invoices', ['id' => $authorized->id]);
        Queue::assertPushed(SyncPropertyTaxLiquidation::class, fn ($job) => $job->invoiceConsecutive === 42);
    }
}
