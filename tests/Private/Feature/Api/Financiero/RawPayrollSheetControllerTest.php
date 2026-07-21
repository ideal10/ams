<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Private\Models\HumanResources\PayrollSheet;
use Database\Factories\FinancieroServicePrincipalFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class RawPayrollSheetControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private FinancieroServicePrincipal $principal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->principal = FinancieroServicePrincipalFactory::new()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_show_returns_entries_for_the_matching_fiscal_year_and_month(): void
    {
        Sanctum::actingAs($this->principal, ['payroll:read'], 'financiero_service');

        $payrollSheet = PayrollSheet::create([
            'filename' => 'planilla.xlsx',
            'path' => 'payroll-sheets/planilla.xlsx',
            'fiscal_year' => 2024,
            'month' => 3,
            'operator' => 'SOI',
        ]);

        $payrollSheet->entries()->create([
            'identification_number' => '123456789',
            'identification_type' => 'cc',
            'days' => 30,
            'is_vacation' => false,
            'is_sick_leave' => false,
            'ibc' => 1000,
            'arl' => 1,
            'ibc_arl' => 1000,
            'employee_pension' => 40,
            'employer_pension' => 120,
            'total_pension' => 160,
            'solidarity_fund' => 0,
            'employee_health' => 40,
            'employer_health' => 85,
            'total_health' => 125,
            'payroll_tax_ibc' => 1000,
            'cajacf' => 40,
            'sena' => 20,
            'icbf' => 30,
            'technical_institutes' => 0,
            'esap' => 0,
        ]);

        $response = $this->getJson('/private/api/financiero/payroll/raw-sheets?'.http_build_query([
            'fiscal_year' => 2024,
            'month' => 3,
        ]));

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonFragment(['identification_number' => '123456789']);
    }

    public function test_show_returns_empty_array_when_no_sheet_matches(): void
    {
        Sanctum::actingAs($this->principal, ['payroll:read'], 'financiero_service');

        $response = $this->getJson('/private/api/financiero/payroll/raw-sheets?'.http_build_query([
            'fiscal_year' => 2024,
            'month' => 3,
        ]));

        $response->assertOk();
        $response->assertExactJson([]);
    }
}
