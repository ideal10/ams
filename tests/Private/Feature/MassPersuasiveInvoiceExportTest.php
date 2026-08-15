<?php

namespace Tests\Private\Feature;

use App\Private\Exports\Treasury\MassPersuasiveInvoiceExport;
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
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TenantTestCase;

class MassPersuasiveInvoiceExportTest extends TenantTestCase
{
    use RefreshDatabase;

    private function setupGenerationWithInvoices(int $propertyCount = 2): PersuasiveInvoiceGeneration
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
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'JUAN PEREZ', 'identification_number' => '111'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000, 'address' => 'CALLE 1'])
            ->create();

        if ($propertyCount > 1) {
            PropertyFactory::new()
                ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'ANA GOMEZ', 'identification_number' => '222'])
                ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 20000, 'address' => 'CARRERA 2'])
                ->create();
        }

        for ($i = 3; $i <= $propertyCount; $i++) {
            PropertyFactory::new()
                ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => "OWNER {$i}", 'identification_number' => (string) (1000 + $i)])
                ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000 + $i, 'address' => "CALLE {$i}"])
                ->create();
        }

        $generation = PersuasiveInvoiceGeneration::create(['from_consecutive' => 1]);
        (new GenerateMassPersuasiveInvoices($generation))->handle(
            app(PropertyTaxDocumentGenerationService::class),
            app(FinancieroTreasuryParameters::class),
        );

        return $generation->refresh();
    }

    public function test_facturacion_sheet_has_correct_headers(): void
    {
        $generation = $this->setupGenerationWithInvoices();
        $path = (new MassPersuasiveInvoiceExport)->generate($generation);

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));
        $sheet = $spreadsheet->getSheetByName('Facturación');

        $this->assertNotNull($sheet);
        $headers = $sheet->rangeToArray('A1:M1')[0];
        $this->assertContains('Código Catastral', $headers);
        $this->assertContains('Propietario', $headers);
        $this->assertContains('Documento', $headers);
        $this->assertContains('Consecutivo', $headers);
        $this->assertContains('Vigencias', $headers);
        $this->assertContains('Total Liquidación', $headers);
        $this->assertContains('Total', $headers);
        $this->assertEquals('Consecutivo', $sheet->getCell('H1')->getValue());
    }

    public function test_facturacion_sheet_has_one_row_per_invoice_with_consecutive(): void
    {
        $generation = $this->setupGenerationWithInvoices(2);
        $path = (new MassPersuasiveInvoiceExport)->generate($generation);

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));
        $sheet = $spreadsheet->getSheetByName('Facturación');

        // Header + 2 data rows
        $this->assertEquals(3, $sheet->getHighestRow());

        $names = array_column($sheet->rangeToArray('C1:C3'), 0);
        $this->assertContains('JUAN PEREZ', $names);
        $this->assertContains('ANA GOMEZ', $names);

        // Consecutives 1 and 2 present in column H
        $consecutives = array_column($sheet->rangeToArray('H1:H3'), 0);
        $this->assertContains('1', $consecutives);
        $this->assertContains('2', $consecutives);
    }

    public function test_facturacion_por_edades_sheet_has_correct_headers(): void
    {
        $generation = $this->setupGenerationWithInvoices(1);
        $path = (new MassPersuasiveInvoiceExport)->generate($generation);

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));
        $sheet = $spreadsheet->getSheetByName('Facturación por edades');

        $this->assertNotNull($sheet);
        $headers = $sheet->rangeToArray('A1:U1')[0];
        $this->assertContains('Consecutivo', $headers);
        $this->assertContains('Vigencia', $headers);
        $this->assertContains('Predial', $headers);
        $this->assertContains('Sobretasa', $headers);
        $this->assertContains('Total Intereses', $headers);
        $this->assertEquals('Consecutivo', $sheet->getCell('F1')->getValue());
        $this->assertEquals('Vigencia', $sheet->getCell('G1')->getValue());
    }

    public function test_facturacion_anos_ant_shows_anos_anteriores_row_when_prior_years_exist(): void
    {
        $generation = $this->setupGenerationWithInvoices(1);

        $invoice = PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->firstOrFail();
        $invoice->update([
            'prior_years_amount' => 500.00,
            'prior_years_from' => 2020,
            'prior_years_to' => 2025,
            'prior_years_predial' => 400.00,
            'prior_years_interest' => 80.00,
            'prior_years_sobretasa' => 20.00,
            'prior_years_descuento' => 0.00,
        ]);

        $path = (new MassPersuasiveInvoiceExport)->generate($generation);

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));
        $sheet = $spreadsheet->getSheetByName('Facturación años ant.');

        // Header + 1 current-year row + 1 AÑOS ANTERIORES row
        $this->assertEquals(3, $sheet->getHighestRow());

        $vigencias = array_column($sheet->rangeToArray('G1:G3'), 0);
        $this->assertStringContainsString('AÑOS ANTERIORES', $vigencias[2]);
        $this->assertStringContainsString('2020', $vigencias[2]);
        $this->assertStringContainsString('2025', $vigencias[2]);
    }

    public function test_facturacion_por_edades_skips_anos_anteriores_row_when_no_prior_years(): void
    {
        $generation = $this->setupGenerationWithInvoices(1);

        $invoice = PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)->firstOrFail();
        $this->assertNull($invoice->prior_years_amount);

        $path = (new MassPersuasiveInvoiceExport)->generate($generation);

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));
        $sheet = $spreadsheet->getSheetByName('Facturación por edades');

        // Header + 1 current-year row only
        $this->assertEquals(2, $sheet->getHighestRow());
    }

    public function test_money_cells_contain_whole_peso_values_not_raw_money_objects(): void
    {
        // Property 1: appraisal_value 10000, rate 10, divisor 1000 -> predial 100.00,
        // no interest/discounts enabled, so total_value == total == 100.
        $generation = $this->setupGenerationWithInvoices(1);

        $path = (new MassPersuasiveInvoiceExport)->generate($generation);
        $spreadsheet = IOFactory::load(storage_path('app/'.$path));

        $facturacion = $spreadsheet->getSheetByName('Facturación');
        $this->assertEquals(100, $facturacion->getCell('I2')->getValue());
        $this->assertEquals(100, $facturacion->getCell('M2')->getValue());

        $porEdades = $spreadsheet->getSheetByName('Facturación por edades');
        $this->assertEquals(10000, $porEdades->getCell('H2')->getValue());
        $this->assertEquals(100, $porEdades->getCell('I2')->getValue());
        $this->assertEquals(100, $porEdades->getCell('U2')->getValue());
    }

    public function test_facturacion_is_first_sheet(): void
    {
        $generation = $this->setupGenerationWithInvoices(1);
        $path = (new MassPersuasiveInvoiceExport)->generate($generation);

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));
        $this->assertEquals('Facturación', $spreadsheet->getSheet(0)->getTitle());
    }

    public function test_generates_a_larger_batch_without_exhausting_memory(): void
    {
        // Regression test for the mass-export OOM: this used to build the entire
        // workbook in PhpSpreadsheet's in-memory-only cell cache. Not large enough to
        // reproduce a 128MB OOM by itself, but exercises the disk-backed
        // SpreadsheetCellCache wiring end-to-end and guards against re-introducing an
        // unbounded in-memory design.
        $propertyCount = 25;
        $generation = $this->setupGenerationWithInvoices($propertyCount);

        $memoryBefore = memory_get_peak_usage(true);
        $path = (new MassPersuasiveInvoiceExport)->generate($generation);
        $memoryAfter = memory_get_peak_usage(true);

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));
        $sheet = $spreadsheet->getSheetByName('Facturación');

        $this->assertEquals($propertyCount + 1, $sheet->getHighestRow());
        $this->assertLessThan(100 * 1024 * 1024, $memoryAfter - $memoryBefore);
    }
}
