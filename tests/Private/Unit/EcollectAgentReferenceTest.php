<?php

namespace Tests\Private\Unit;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Private\Services\Treasury\EcollectAgentReference;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EcollectAgentReferenceTest extends TestCase
{
    #[DataProvider('barcodeFields')]
    public function test_it_reads_the_service_code_and_consecutive_from_the_8020_field(string $field, string $kind, string $consecutive): void
    {
        $result = (new EcollectAgentReference)->interpret(null, $field, null);

        $this->assertSame($kind, $result['kind']);
        $this->assertSame($consecutive, $result['reference2']);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function barcodeFields(): array
    {
        return [
            'property tax' => ['010000042111005001', 'property_tax', '42'],
            'ica' => ['020700001111005001', 'ica', '700001'],
            'the rest is ignored' => ['010000042', 'property_tax', '42'],
            'another service' => ['090000042111005001', 'unknown', '42'],
        ];
    }

    public function test_a_plain_consecutive_is_used_as_is_and_the_service_code_picks_the_kind(): void
    {
        $reference = new EcollectAgentReference;

        $this->assertSame(['kind' => 'ica', 'reference2' => '700001'], $reference->interpret('02', '700001', null));
        $this->assertSame(['kind' => 'property_tax', 'reference2' => 'abc'], $reference->interpret('01', 'abc', null));
    }

    public function test_a_blank_service_code_is_a_hard_error_without_a_barcode(): void
    {
        $reference = new EcollectAgentReference;

        $this->assertSame(['kind' => 'missing_service_code', 'reference2' => '1001'], $reference->interpret(null, '1001', null));
        $this->assertSame(['kind' => 'missing_service_code', 'reference2' => null], $reference->interpret(null, null, null));
        $this->assertSame(['kind' => 'missing_service_code', 'reference2' => '1001'], $reference->interpret('', '1001', null));
    }

    public function test_the_settings_overrides_are_honoured(): void
    {
        $setting = new ElectronicPaymentSetting(['type' => 'ecollect', 'settings' => ['property_tax_service_code' => '11', 'ica_service_code' => '12']]);
        $reference = new EcollectAgentReference;

        $this->assertSame('property_tax', $reference->interpret(null, '110000042111005001', $setting)['kind']);
        $this->assertSame('ica', $reference->interpret(null, '120000042111005001', $setting)['kind']);
        $this->assertSame('unknown', $reference->interpret(null, '010000042111005001', $setting)['kind']);
    }
}
