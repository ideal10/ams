<?php

namespace Tests\Private\Feature;

use App\Private\Exports\Treasury\MassAccountStatementExport;
use App\Private\Jobs\Treasury\GenerateMassAccountStatements;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TenantTestCase;

class MassGenerationExportsTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_statement_export_contains_owner_and_concept_columns_and_summary_sheet(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);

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
}
