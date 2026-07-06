<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassAccountStatements;
use App\Private\Jobs\Treasury\GenerateMassInvoices;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyTax\MassInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class MassGenerationJobsTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2025, 'interest_start_year' => 2027]);

        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
    }

    private function makeProperty(float $appraisal): void
    {
        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => $appraisal])
            ->create();
    }

    public function test_mass_invoices_skip_properties_below_minimum_debt(): void
    {
        $this->makeProperty(10000);   // debt = 100
        $this->makeProperty(100000);  // debt = 1000

        $generation = MassInvoiceGeneration::create(['minimum_debt' => 500]);

        (new GenerateMassInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class)
        );

        $generation->refresh();

        $this->assertEquals(1, Invoice::where('mass_invoice_generation_id', $generation->id)->count());
        $this->assertEquals('completed', $generation->state);
        $this->assertContains('skipped', array_column($generation->log_entries, 'type'));
    }

    public function test_mass_invoices_apply_year_range(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2025])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = MassInvoiceGeneration::create(['from_year' => 2026, 'to_year' => 2026]);

        (new GenerateMassInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class)
        );

        $invoice = Invoice::where('mass_invoice_generation_id', $generation->id)->firstOrFail();
        $this->assertEquals([2026], $invoice->years);
    }

    public function test_mass_account_statements_skip_properties_below_minimum_debt(): void
    {
        $this->makeProperty(10000);   // debt = 100
        $this->makeProperty(100000);  // debt = 1000

        $generation = MassAccountStatementGeneration::create(['minimum_debt' => 500]);

        (new GenerateMassAccountStatements($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class)
        );

        $this->assertEquals(
            1,
            AccountStatement::where('mass_account_statement_generation_id', $generation->id)->count()
        );
    }

    public function test_bundle_endpoint_dispatches_bundle_job(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $user = \Database\Factories\Private\Models\PrivateUserFactory::new()->create();

        $generation = MassInvoiceGeneration::create([]);

        $response = $this->actingAs($user, 'private')
            ->post(route('private.treasury.mass_invoice_generations.bundle', $generation), [
                'from_consecutive' => 1,
                'to_consecutive' => 100,
            ]);

        $response->assertRedirect();
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Private\Jobs\Treasury\GenerateMassInvoiceDocumentBundle::class);
        $this->assertEquals('pending', $generation->fresh()->bundle_state);
    }
}
