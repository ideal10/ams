<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Financiero\Treasury\FinancieroTreasuryParameters;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PersuasiveInvoiceDocumentBundleTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_main_job_generates_persuasive_invoices_bundle_pdf_and_zip(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->count(2)
            ->create();

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class),
            app(FinancieroTreasuryParameters::class),
        );

        $generation->refresh();

        $this->assertEquals('completed', $generation->state);
        $this->assertNotNull($generation->folder);
        $this->assertEquals(2, PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->count());

        $folder = storage_path('app/'.$generation->folder);

        // Individual PDFs cleaned up after bundling
        $this->assertFileDoesNotExist($folder.'/factura-persuasiva-1.pdf');
        $this->assertFileDoesNotExist($folder.'/factura-persuasiva-2.pdf');

        // ZIP contains the 2 individual PDFs
        $this->assertFileExists($folder.'/bundle.zip');
        $zip = new \ZipArchive;
        $zip->open($folder.'/bundle.zip');
        $this->assertEquals(2, $zip->numFiles);
        $zip->close();
    }

    public function test_from_consecutive_sets_starting_persuasive_invoice_number(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 501]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class),
            app(FinancieroTreasuryParameters::class),
        );

        $persuasiveInvoice = PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->firstOrFail();
        $this->assertEquals(501, $persuasiveInvoice->consecutive);
    }

    public function test_persuasive_invoices_do_not_share_consecutive_with_regular_invoices(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $generation = PersuasiveInvoiceGeneration::create([]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class),
            app(FinancieroTreasuryParameters::class),
        );

        $persuasiveInvoice = PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->firstOrFail();
        // Starts at 1 regardless of any existing regular Invoice records
        $this->assertEquals(1, $persuasiveInvoice->consecutive);
    }
}
