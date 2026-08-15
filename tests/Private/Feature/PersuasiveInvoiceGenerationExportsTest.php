<?php

namespace Tests\Private\Feature;

use App\Private\Exports\Treasury\MassAccountStatementExport;
use App\Private\Jobs\Treasury\GenerateMassAccountStatements;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TenantTestCase;

class PersuasiveInvoiceGenerationExportsTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_statement_export_contains_owner_and_concept_columns_and_summary_sheet(): void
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
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'JUAN PEREZ', 'identification_number' => '123456'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000, 'address' => 'CALLE 1 # 2-3'])
            ->create();

        $generation = MassAccountStatementGeneration::create([]);
        (new GenerateMassAccountStatements($generation))->handle(app(PropertyTaxDocumentGenerationService::class));

        $path = (new MassAccountStatementExport)->generate($generation->refresh());

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));

        $detail = $spreadsheet->getSheetByName('Detalle');
        $this->assertNotNull($detail);
        $headers = $detail->rangeToArray('A1:U1')[0];
        $this->assertContains('Propietario', $headers);
        $this->assertContains('Documento', $headers);
        $this->assertContains('Dirección', $headers);
        $this->assertContains('Predial', $headers);
        $this->assertContains('Bomberil', $headers);

        $firstRow = $detail->rangeToArray('A2:U2')[0];
        $this->assertContains('JUAN PEREZ', $firstRow);
        $this->assertContains('123456', $firstRow);

        $summary = $spreadsheet->getSheetByName('Resumen');
        $this->assertNotNull($summary);
        $this->assertEquals('Vigencia', $summary->getCell('A1')->getValue());
    }

    public function test_statement_export_cartera_sheet_aggregates_per_property(): void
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

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'ANA GOMEZ', 'identification_number' => '222'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 20000, 'address' => 'CARRERA 2'])
            ->create();

        $generation = MassAccountStatementGeneration::create([]);
        (new GenerateMassAccountStatements($generation))->handle(app(PropertyTaxDocumentGenerationService::class));
        $path = (new MassAccountStatementExport)->generate($generation->refresh());

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));

        // Cartera must be the first sheet the user sees
        $this->assertEquals('Cartera', $spreadsheet->getSheet(0)->getTitle());

        $cartera = $spreadsheet->getSheetByName('Cartera');
        $this->assertNotNull($cartera);

        // Headers present
        $headers = $cartera->rangeToArray('A1:L1')[0];
        $this->assertContains('Código Catastral', $headers);
        $this->assertContains('Propietario', $headers);
        $this->assertContains('Vigencias', $headers);
        $this->assertContains('Total', $headers);

        // One row per property: header + 2 data rows = highest row 3
        $this->assertEquals(3, $cartera->getHighestRow());

        // Both owner names appear somewhere in column C (Propietario)
        $names = array_column($cartera->rangeToArray('C1:C3'), 0);
        $this->assertContains('JUAN PEREZ', $names);
        $this->assertContains('ANA GOMEZ', $names);
    }
}
