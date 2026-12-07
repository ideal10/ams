<?php

namespace Tests\Office\Unit;

use App\Office\Models\Treasury\ElectronicPaymentSetting;
use App\Office\Services\Treasury\EcollectAgentReference;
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
            'agreement installment invoice' => ['040000052111005057', 'agreement_installment', '52'],
            'the rest is ignored' => ['010000042', 'property_tax', '42'],
            'another service' => ['090000042111005001', 'unknown', '42'],
        ];
    }

    #[DataProvider('separatedFields')]
    public function test_it_reads_the_service_code_and_consecutive_split_by_a_separator(string $field, string $kind, string $consecutive): void
    {
        $result = (new EcollectAgentReference)->interpret('01', $field, null);

        $this->assertSame($kind, $result['kind']);
        $this->assertSame($consecutive, $result['reference2']);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function separatedFields(): array
    {
        return [
            'dash' => ['01-0000042', 'property_tax', '42'],
            'the code wins over the service code' => ['02-700001', 'ica', '700001'],
            'space' => ['02 700001', 'ica', '700001'],
            'agreement installment' => ['04-0000052', 'agreement_installment', '52'],
            'several separators' => ['01 - 42', 'property_tax', '42'],
            'another service' => ['09-0000042', 'unknown', '42'],
        ];
    }

    #[DataProvider('notSeparatedFields')]
    public function test_values_not_in_the_separated_form_are_used_as_is(string $field): void
    {
        $this->assertNull((new EcollectAgentReference)->parseSeparatedField($field));
        $this->assertSame(['kind' => 'ica', 'reference2' => $field], (new EcollectAgentReference)->interpret('02', $field, null));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notSeparatedFields(): array
    {
        return [
            'letters only' => ['abc'],
            'one leading digit' => ['1-0000042'],
            'three leading digits' => ['001-42'],
            'no consecutive' => ['01-'],
            'trailing letters' => ['01-42A'],
        ];
    }

    public function test_a_plain_consecutive_is_used_as_is_and_the_service_code_picks_the_kind(): void
    {
        $reference = new EcollectAgentReference;

        $this->assertSame(['kind' => 'ica', 'reference2' => '700001'], $reference->interpret('02', '700001', null));
        $this->assertSame(['kind' => 'property_tax', 'reference2' => 'abc'], $reference->interpret('01', 'abc', null));
        $this->assertSame(['kind' => 'agreement_installment', 'reference2' => '52'], $reference->interpret('04', '52', null));
        $this->assertSame(['kind' => 'agreement_installment', 'reference2' => null], $reference->interpret('04', null, null));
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
        $setting = new ElectronicPaymentSetting(['type' => 'ecollect', 'settings' => ['property_tax_service_code' => '11', 'ica_service_code' => '12', 'agreement_installment_service_code' => '14']]);
        $reference = new EcollectAgentReference;

        $this->assertSame('property_tax', $reference->interpret(null, '110000042111005001', $setting)['kind']);
        $this->assertSame('ica', $reference->interpret(null, '120000042111005001', $setting)['kind']);
        $this->assertSame('agreement_installment', $reference->interpret(null, '140000052111005057', $setting)['kind']);
        $this->assertSame('agreement_installment', $reference->interpret('14', '52', $setting)['kind']);
        $this->assertSame('unknown', $reference->interpret(null, '010000042111005001', $setting)['kind']);
        $this->assertSame('unknown', $reference->interpret(null, '040000052111005057', $setting)['kind']);
    }

    public function test_the_other_collections_code_is_read_from_the_barcode_and_the_service_code(): void
    {
        $reference = new EcollectAgentReference;

        $this->assertSame(['kind' => 'other_collection', 'reference2' => '17'], $reference->interpret(null, '030000017000000000', null));
        $this->assertSame(['kind' => 'other_collection', 'reference2' => '17'], $reference->interpret(null, '03-0000017', null));
        $this->assertSame(['kind' => 'other_collection', 'reference2' => '17'], $reference->interpret('03', '17', null));
        $this->assertSame('other_collection', $reference->interpret('03', null, null)['kind']);
    }

    public function test_the_other_collections_code_override_is_honoured(): void
    {
        $setting = new ElectronicPaymentSetting(['type' => 'ecollect', 'settings' => ['other_collections_service_code' => '13']]);
        $reference = new EcollectAgentReference;

        $this->assertSame('other_collection', $reference->interpret(null, '130000017000000000', $setting)['kind']);
        $this->assertSame('unknown', $reference->interpret(null, '030000017000000000', $setting)['kind']);
    }
}
