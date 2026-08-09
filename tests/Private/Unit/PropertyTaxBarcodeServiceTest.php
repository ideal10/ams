<?php

namespace Tests\Private\Unit;

use App\Private\Services\Treasury\PropertyTaxBarcodeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PropertyTaxBarcodeServiceTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_builds_barcode_matching_current_format(): void
    {
        $service = new PropertyTaxBarcodeService;

        $barcode = $service->fromConfig(
            (object) ['codigo' => '1234567', 'codini' => '415'],
            consecutive: 42,
            amount: '1531900.75',
            due_date: Carbon::parse('2026-08-15'),
        );

        $this->assertSame(
            chr(241).'4151234567'.'80201'.'0000042'.chr(241).'3900'.'01531900'.chr(241).'96'.'20260815',
            $barcode['raw'],
        );
        $this->assertSame(
            '(415)1234567(8020)10000042(3900)01531900(96)20260815',
            $barcode['human'],
        );
    }

    public function test_truncates_cents_rather_than_rounding(): void
    {
        // 1234.99 must truncate to 1234, not round/ceil to 1235 — the barcode
        // keeps the legacy truncation contract even though display surfaces
        // elsewhere now round up.
        $service = new PropertyTaxBarcodeService;

        $barcode = $service->fromConfig(
            (object) ['codigo' => '1234567', 'codini' => '415'],
            consecutive: 1,
            amount: '1234.99',
            due_date: Carbon::parse('2026-08-15'),
        );

        $this->assertStringContainsString('3900'.'00001234', $barcode['raw']);
        $this->assertStringContainsString('(3900)00001234', $barcode['human']);
    }

    public function test_generate_returns_null_when_legacy_database_is_unavailable(): void
    {
        $service = new PropertyTaxBarcodeService;

        $this->assertNull($service->generate(1, '1000', Carbon::parse('2026-08-15')));
    }
}
