<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Support\Facades\Queue;
use Tests\Office\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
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

        $this->deleteJson(route('office.api.financiero.property-tax.invoices.destroy', 41))
            ->assertOk()
            ->assertJsonStructure(['annulled_at']);

        $this->assertTrue($invoice->fresh()->isAnnulled());
    }

    public function test_destroy_is_idempotent(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $this->makeInvoice(consecutive: 41);

        $first = $this->deleteJson(route('office.api.financiero.property-tax.invoices.destroy', 41))->assertOk();
        $second = $this->deleteJson(route('office.api.financiero.property-tax.invoices.destroy', 41))->assertOk();

        $this->assertNotNull($first->json('annulled_at'));
        $this->assertSame($first->json('annulled_at'), $second->json('annulled_at'));
    }

    public function test_destroy_refuses_a_paid_invoice(): void
    {
        $this->actAsFinanciero(['property-tax:write']);
        $invoice = $this->makeInvoice(consecutive: 41);
        $invoice->forceFill(['paid_at' => now()])->save();

        $this->deleteJson(route('office.api.financiero.property-tax.invoices.destroy', 41))
            ->assertConflict()
            ->assertJsonPath('message', __('exceptions.office.treasury.property_tax.cannot_annul_paid_invoice'));

        $this->assertFalse($invoice->fresh()->isAnnulled());
    }

    public function test_destroy_requires_the_write_ability(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $invoice = $this->makeInvoice(consecutive: 41);

        $this->deleteJson(route('office.api.financiero.property-tax.invoices.destroy', 41))->assertForbidden();

        $this->assertNull($invoice->fresh()->annulled_at);
    }

    public function test_destroy_returns_not_found_for_an_unknown_consecutive(): void
    {
        $this->actAsFinanciero(['property-tax:write']);

        $this->deleteJson(route('office.api.financiero.property-tax.invoices.destroy', 999))->assertNotFound();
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

        $this->deleteJson(route('office.api.financiero.property-tax.invoices.destroy', 42))->assertOk();

        $this->assertTrue($authorized->fresh()->isAnnulled());
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => $job->posting->idempotency_key === 'invoice:42:sync:1');
    }
}
