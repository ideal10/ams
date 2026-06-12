<?php

namespace Tests\Private\Unit;

use App\Private\Enums\HumanResources\PayrollSheetFormat;
use App\Private\Helpers\HumanResources\AportesEnLineaPayrollSheetParser;
use App\Private\Helpers\HumanResources\AsopagosPayrollSheetParser;
use App\Private\Helpers\HumanResources\SoiPayrollSheetParser;
use Tests\TenantTestCase;

class HumanResourcesPayrollSheetFormatTest extends TenantTestCase
{
    public function test_payroll_sheet_formats_keep_legacy_stored_values(): void
    {
        $this->assertSame([
            'SOI',
            'Asopagos',
            'Aportes En Linea',
        ], PayrollSheetFormat::getValues());
    }

    public function test_payroll_sheet_formats_resolve_english_parser_classes(): void
    {
        $this->assertSame(SoiPayrollSheetParser::class, PayrollSheetFormat::SOI->parser());
        $this->assertSame(AsopagosPayrollSheetParser::class, PayrollSheetFormat::ASOPAGOS->parser());
        $this->assertSame(AportesEnLineaPayrollSheetParser::class, PayrollSheetFormat::APORTES_EN_LINEA->parser());
    }
}
