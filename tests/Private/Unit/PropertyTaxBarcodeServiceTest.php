<?php

namespace Tests\Private\Unit;

use App\Admin\Models\ElectronicPaymentSetting;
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
        $this->tenant->update(['bank_account' => '111005001']);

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
        $this->tenant->update(['bank_account' => '111005001']);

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
        $this->tenant->update(['bank_account' => '111005001']);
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

    public function test_the_8020_segment_carries_the_given_service_code(): void
    {
        $barcode = app(PropertyTaxBarcodeService::class)->fromConfig(
            (object) ['codigo' => '1234567', 'codini' => '415'],
            consecutive: 42,
            amount: MoneyFactory::fromDecimalString('1000'),
            due_date: Carbon::parse('2026-08-15'),
            service_code: '02',
        );

        $this->assertStringContainsString('8020'.'02'.'0000042', $barcode['raw']);
        $this->assertStringContainsString('(8020)02'.'0000042', $barcode['human']);
    }

    public function test_uses_the_tenants_bank_account_when_present(): void
    {
        $this->tenant->update(['bank_account' => '999000111']);

        $barcode = app(PropertyTaxBarcodeService::class)->fromConfig(
            (object) ['codigo' => '1234567', 'codini' => '415'],
            consecutive: 42,
            amount: MoneyFactory::fromDecimalString('1000'),
            due_date: Carbon::parse('2026-08-15'),
        );

        $this->assertStringContainsString('0000042'.'999000111', $barcode['raw']);
        $this->assertStringContainsString('0000042'.'999000111', $barcode['human']);
    }

    public function test_falls_back_to_the_default_bank_account_when_the_tenant_has_none(): void
    {
        $this->tenant->update(['bank_account' => null]);

        $barcode = app(PropertyTaxBarcodeService::class)->fromConfig(
            (object) ['codigo' => '1234567', 'codini' => '415'],
            consecutive: 42,
            amount: MoneyFactory::fromDecimalString('1000'),
            due_date: Carbon::parse('2026-08-15'),
        );

        $this->assertStringContainsString('0000042'.PropertyTaxBarcodeService::DEFAULT_BANK_ACCOUNT, $barcode['raw']);
        $this->assertStringContainsString('0000042'.PropertyTaxBarcodeService::DEFAULT_BANK_ACCOUNT, $barcode['human']);
    }

    public function test_generate_uses_the_tenants_property_tax_service_code_override(): void
    {
        $this->tenant->update(['bank_account' => '111005001']);
        Http::fake(['*/api/barcode-configuration' => Http::response(['codigo' => '1234567', 'codini' => '415'])]);

        $tenantId = tenant()->id;
        tenancy()->central(fn () => ElectronicPaymentSetting::create([
            'tenant_id' => $tenantId,
            'type' => 'ecollect',
            'is_active' => true,
            'settings' => ['entity_code' => 'E', 'api_key' => 'K', 'service_code' => '1001', 'property_tax_service_code' => '07'],
        ]));

        $barcode = app(PropertyTaxBarcodeService::class)->generate(42, MoneyFactory::fromDecimalString('1531900.00'), Carbon::parse('2026-08-15'));

        $this->assertSame('(415)1234567(8020)070000042111005001(3900)0001531900(96)20260815', $barcode['human']);
    }
}
