<?php

namespace Tests\Private\Unit;

use App\Private\Services\Treasury\PropertyTaxBarcodeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class PropertyTaxBarcodeServiceTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_builds_type_one_barcode_matching_v01_format(): void
    {
        $service = new PropertyTaxBarcodeService;

        $barcode = $service->fromConfig(
            (object) ['codigo' => '1234567', 'codini' => '415', 'tipo_barras' => 1],
            consecutive: 42,
            amount: 1531900.75,
            due_date: Carbon::parse('2026-08-15'),
        );

        $this->assertSame(
            chr(241).'4151234567802001'.'0000042'.'111005001'.chr(241).'39000001531900'.chr(241).'9620260815',
            $barcode['raw'],
        );
        $this->assertSame(
            '(415)1234567(8020)010000042111005001(3900)0001531900(96)20260815',
            $barcode['human'],
        );
    }

    public function test_builds_type_two_barcode_matching_v01_format(): void
    {
        $service = new PropertyTaxBarcodeService;

        $barcode = $service->fromConfig(
            (object) ['codigo' => '1234567', 'codini' => '415', 'tipo_barras' => 2],
            consecutive: 42,
            amount: 1531900.0,
            due_date: Carbon::parse('2026-08-15'),
        );

        $this->assertSame(
            chr(241).'41512345678020'.'2026'.'0042'.chr(241).'390001531900'.chr(241).'9620260815',
            $barcode['raw'],
        );
        $this->assertSame(
            '(415)1234567(8020)20260042(3900)01531900(96)20260815',
            $barcode['human'],
        );
    }

    public function test_generate_returns_null_when_legacy_database_is_unavailable(): void
    {
        $service = new PropertyTaxBarcodeService;

        $this->assertNull($service->generate(1, 1000, Carbon::parse('2026-08-15')));
    }
}
