<?php

namespace Tests\Office\Unit\Parties;

use App\Enums\IdType;
use App\Office\Enums\Parties\PersonType;
use App\Office\Services\Parties\IdentificationNumber;
use App\Office\Services\Parties\NameSimilarity;
use App\Office\Services\Parties\TerceroMapper;
use Tests\TestCase;

class PartyMappingTest extends TestCase
{
    public function test_identification_types_map_to_and_from_dian_codes(): void
    {
        $this->assertSame('13', IdType::CC->dianCode());
        $this->assertSame('31', IdType::NIT->dianCode());
        $this->assertNull(IdType::BLANK->dianCode());
        $this->assertSame(IdType::NIT, IdType::fromDian(' 31 '));
        $this->assertNull(IdType::fromDian('99'));
        $this->assertNull(IdType::fromDian(null));

        foreach (IdType::cases() as $type) {
            if ($type->dianCode() !== null) {
                $this->assertSame($type, IdType::fromDian($type->dianCode()));
            }
        }
    }

    public function test_numbers_are_normalized_and_placeholders_detected(): void
    {
        $this->assertSame('900123456', IdentificationNumber::normalize('900.123.456-7', IdType::NIT));
        $this->assertSame('9001234567', IdentificationNumber::normalize('900.123.456-7', IdType::CC), 'Only a NIT has a verification digit.');
        $this->assertSame('1006', IdentificationNumber::normalize(' 1.006 '));
        $this->assertSame('AB123', IdentificationNumber::normalize('ab 123'));

        $this->assertTrue(IdentificationNumber::isPlaceholder('0000'));
        $this->assertTrue(IdentificationNumber::isPlaceholder('1111111'));
        $this->assertTrue(IdentificationNumber::isPlaceholder('12'));
        $this->assertTrue(IdentificationNumber::isPlaceholder('123456', IdType::BLANK));
        $this->assertFalse(IdentificationNumber::isPlaceholder('1006'));
    }

    public function test_names_are_close_when_they_name_the_same_party(): void
    {
        $this->assertTrue(NameSimilarity::isClose('José  Pérez', 'JOSE PEREZ'));
        $this->assertTrue(NameSimilarity::isClose('JUAN PEREZ', 'PEREZ GOMEZ JUAN CARLOS'));
        $this->assertTrue(NameSimilarity::isClose('ACME S.A.S.', 'ACME SAS'));
        $this->assertTrue(NameSimilarity::isClose('MARIA FERNANDA LOPES', 'MARIA FERNANDA LOPEZ'));
        $this->assertFalse(NameSimilarity::isClose('JUAN PEREZ', 'MARIA PEREZ'));
        $this->assertFalse(NameSimilarity::isClose('JUAN RODRIGUEZ', 'LOPEZ MARIA'));
        $this->assertFalse(NameSimilarity::isClose('', 'ANA'));
    }

    public function test_a_tercero_maps_to_party_fields_and_back_without_empty_values(): void
    {
        $party = TerceroMapper::toParty([
            'identification_number' => '800197268', 'document_type' => '31', 'verification_digit' => '4', 'person_type' => 'legal',
            'business_name' => 'DIAN', 'name' => 'DIAN', 'first_name' => '', 'email' => 'x@dian.gov.co', 'is_taxpayer' => true, 'is_active' => false,
        ]);

        $this->assertSame([IdType::NIT, PersonType::Legal, '4', null, false], [$party['identification_type'], $party['person_type'], $party['verification_digit'], $party['first_name'], $party['is_active']]);
        $this->assertSame(IdType::PP, TerceroMapper::toParty(['document_type' => '99'], IdType::PP)['identification_type'], 'An unknown code keeps the type AMS had.');

        $this->assertSame([
            'document_type' => '31', 'person_type' => 'legal', 'identification_number' => '800197268', 'business_name' => 'DIAN',
            'email' => 'x@dian.gov.co', 'is_taxpayer' => true,
        ], TerceroMapper::toTercero($party)->body());
        $this->assertSame(['is_taxpayer' => false, 'expected_fingerprint' => 'a', 'user_document' => '1010'], TerceroMapper::toTercero(['is_taxpayer' => false], 'a', '1010')->body());
    }

    public function test_the_dian_iva_codes_are_sent_as_financieros_regime_ids(): void
    {
        $this->assertSame('2', TerceroMapper::toTercero(['tax_regime' => '49'])->taxRegime);
        $this->assertSame('1', TerceroMapper::toTercero(['tax_regime' => '48'])->taxRegime);
        $this->assertSame('2', TerceroMapper::toTercero(['tax_regime' => '2'])->taxRegime);
        $this->assertArrayNotHasKey('tax_regime', TerceroMapper::toTercero(['tax_regime' => null])->body());
    }
}
