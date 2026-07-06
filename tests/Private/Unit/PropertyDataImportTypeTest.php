<?php

namespace Tests\Private\Unit;

use App\Private\Enums\Treasury\PropertyDataImportType;
use App\Private\Models\Treasury\PropertyDataImportResult;
use Tests\TestCase;

class PropertyDataImportTypeTest extends TestCase
{
    public function test_enum_values_and_labels(): void
    {
        $this->assertEquals('igac_r1', PropertyDataImportType::IGAC_R1->value);
        $this->assertEquals('igac_r2', PropertyDataImportType::IGAC_R2->value);
        $this->assertEquals('igac_res', PropertyDataImportType::IGAC_RES->value);

        $this->assertEquals([312, 297], PropertyDataImportType::IGAC_R1->lineWidths());
        $this->assertEquals([312, 297], PropertyDataImportType::IGAC_R2->lineWidths());
        $this->assertEquals([410], PropertyDataImportType::IGAC_RES->lineWidths());
    }

    public function test_readable_type_supports_legacy_migrated_values(): void
    {
        $result = new PropertyDataImportResult(['type' => 'igac_r2']);
        $this->assertEquals('IGAC Anual R2 (Estratos)', $result->readable_type);

        // Rows migrated from v0.1 by MigrateDFU carry raw legacy types.
        $legacy = new PropertyDataImportResult(['type' => 'r1']);
        $this->assertEquals('IGAC Anual R1', $legacy->readable_type);

        $unknown = new PropertyDataImportResult(['type' => 'mystery']);
        $this->assertEquals('mystery', $unknown->readable_type);
    }
}
