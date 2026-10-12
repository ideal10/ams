<?php

namespace Tests\Private\Unit;

use App\Private\Services\Treasury\PropertyTaxBarcodeService;
use App\Private\Support\Money\MoneyFactory;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class PropertyTaxBarcodeServiceTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_builds_barcode_matching_current_format(): void
    {
        $service = app(PropertyTaxBarcodeService::class);

        $barcode = $service->fromConfig(
            (object) ['codigo' => '1234567', 'codini' => '415'],
            consecutive: 42,
            amount: MoneyFactory::fromDecimalString('1531900.00'),
            due_date: Carbon::parse('2026-08-15'),
        );

        $this->assertSame(
            chr(241).'4151234567'.'802001'.'0000042'.'111005001'.chr(241).'3900'.'0001531900'.chr(241).'96'.'20260815',
            $barcode['raw'],
        );
        $this->assertSame(
            '(415)1234567(8020)01'.'0000042'.'111005001'.'(3900)'.'0001531900'.'(96)20260815',
            $barcode['human'],
        );
    }

    public function test_rounds_cents_up_rather_than_truncating(): void
    {
        // 1234.01 must ceil to 1235, matching v0.1's Round::pesos() (ceil),
        // which is applied to the liquidation total before it ever reaches
        // the barcode or eCollect's TransValue.
        $service = app(PropertyTaxBarcodeService::class);

        $barcode = $service->fromConfig(
            (object) ['codigo' => '1234567', 'codini' => '415'],
            consecutive: 1,
            amount: MoneyFactory::fromDecimalString('1234.01'),
            due_date: Carbon::parse('2026-08-15'),
        );

        $this->assertStringContainsString('3900'.'0000001235', $barcode['raw']);
        $this->assertStringContainsString('(3900)'.'0000001235', $barcode['human']);
    }

    public function test_generate_builds_barcode_from_the_financiero_bridge_configuration(): void
    {
        Http::fake(['*/api/barcode-configuration' => Http::response(['codigo' => '1234567', 'codini' => '415'])]);

        $barcode = app(PropertyTaxBarcodeService::class)->generate(42, MoneyFactory::fromDecimalString('1531900.00'), Carbon::parse('2026-08-15'));

        $this->assertSame('(415)1234567(8020)010000042111005001(3900)0001531900(96)20260815', $barcode['human']);
    }

    public function test_generate_returns_null_when_financiero_has_no_active_configuration(): void
    {
        Http::fake(['*/api/barcode-configuration' => Http::response(['codigo' => null, 'codini' => null])]);

        $this->assertNull(app(PropertyTaxBarcodeService::class)->generate(1, MoneyFactory::fromDecimalString('1000'), Carbon::parse('2026-08-15')));
    }

    public function test_generate_returns_null_when_financiero_is_unavailable(): void
    {
        Http::fake(['*/api/barcode-configuration' => Http::response(['error' => 'down'], 500)]);

        $this->assertNull(app(PropertyTaxBarcodeService::class)->generate(1, MoneyFactory::fromDecimalString('1000'), Carbon::parse('2026-08-15')));
    }
}
