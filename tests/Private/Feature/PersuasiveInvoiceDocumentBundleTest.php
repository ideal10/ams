<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\GenerateMassInvoiceDocumentBundle;
use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PersuasiveInvoiceDocumentBundleTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_generates_combined_pdf_and_zip_for_generation(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->count(2)
            ->create();

        $generation = PersuasiveInvoiceGeneration::create([]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(app(PropertyTaxDocumentGenerationService::class));

        (new GenerateMassInvoiceDocumentBundle($generation))->handle();

        $generation->refresh();

        $this->assertEquals('completed', $generation->bundle_state);
        $this->assertFileExists(storage_path('app/'.$generation->pdf_bundle_path));
        $this->assertFileExists(storage_path('app/'.$generation->zip_bundle_path));

        $zip = new \ZipArchive;
        $zip->open(storage_path('app/'.$generation->zip_bundle_path));
        $this->assertEquals(2, $zip->numFiles);
        $zip->close();
    }
}
