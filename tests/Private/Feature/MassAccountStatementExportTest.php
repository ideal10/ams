<?php

namespace Tests\Private\Feature;

use App\Private\Exports\Treasury\MassAccountStatementExport;
use App\Private\Jobs\Treasury\GenerateMassAccountStatements;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TenantTestCase;

class MassAccountStatementExportTest extends TenantTestCase
{
    use RefreshDatabase;

    private function setupGenerationWithStatements(): MassAccountStatementGeneration
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'JUAN PEREZ', 'identification_number' => '111'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000, 'address' => 'CALLE 1'])
            ->create();

        $generation = MassAccountStatementGeneration::create([]);
        (new GenerateMassAccountStatements($generation))->handle(app(PropertyTaxDocumentGenerationService::class));

        return $generation->refresh();
    }

    public function test_money_cells_contain_whole_peso_values_not_raw_money_objects(): void
    {
        // Property: appraisal_value 10000, rate 10, divisor 1000 -> predial 100.00,
        // no interest/discounts enabled, so total_value == total == 100.
        $generation = $this->setupGenerationWithStatements();

        $path = (new MassAccountStatementExport)->generate($generation);
        $spreadsheet = IOFactory::load(storage_path('app/'.$path));

        $detail = $spreadsheet->getSheetByName('Detalle');
        $this->assertNotNull($detail);
        $this->assertEquals(10000, $detail->getCell('G2')->getValue());
        $this->assertEquals(100, $detail->getCell('H2')->getValue());
        $this->assertEquals(100, $detail->getCell('L2')->getValue());
        $this->assertEquals(100, $detail->getCell('U2')->getValue());

        $summary = $spreadsheet->getSheetByName('Resumen');
        $this->assertNotNull($summary);
        $this->assertEquals(2026, $summary->getCell('A2')->getValue());
        $this->assertEquals(1, $summary->getCell('B2')->getValue());
        $this->assertEquals(100, $summary->getCell('C2')->getValue());
        $this->assertEquals(100, $summary->getCell('E2')->getValue());
        $this->assertEquals('TOTAL', $summary->getCell('A3')->getValue());
        $this->assertEquals(100, $summary->getCell('E3')->getValue());

        $cartera = $spreadsheet->getSheetByName('Cartera');
        $this->assertNotNull($cartera);
        $this->assertEquals(100, $cartera->getCell('H2')->getValue());
        $this->assertEquals(100, $cartera->getCell('L2')->getValue());
    }

    public function test_cartera_is_first_sheet(): void
    {
        $generation = $this->setupGenerationWithStatements();
        $path = (new MassAccountStatementExport)->generate($generation);

        $spreadsheet = IOFactory::load(storage_path('app/'.$path));
        $this->assertEquals('Cartera', $spreadsheet->getSheet(0)->getTitle());
    }
}
