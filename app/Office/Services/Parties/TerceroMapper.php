<?php

namespace App\Office\Services\Parties;

use App\Enums\IdType;
use App\Office\Enums\Parties\PersonType;
use App\Office\Models\Parties\Party;
use App\Office\Services\Financiero\Bridge\Messages\TercerosSave;
use Illuminate\Support\Str;

/**
 * Translates between a party's shared fields and a Financiero third party
 * (`terceros`) as `FinancieroTerceros` sends and receives it. Financiero
 * codes identification types the DIAN way (`IdType::dianCode()`).
 */
final class TerceroMapper
{
    /** Party fields sent to Financiero under the same key. */
    private const array SAME_KEYS = [
        'identification_number', 'first_name', 'middle_name', 'first_surname', 'second_surname', 'business_name',
        'address', 'phone', 'mobile_phone', 'email', 'website', 'department_code', 'municipality_code', 'tax_regime',
    ];

    /**
     * DIAN tax responsibility codes a form may send for the IVA regime, and
     * Financiero's `regimen` ids (1 responsible for IVA, 2 not responsible).
     */
    private const array DIAN_REGIMES = ['48' => '1', '49' => '2'];

    /**
     * A Financiero third party as party attributes. An unknown document type
     * keeps `$fallbackType`.
     *
     * @param  array<string, mixed>  $tercero
     * @return array<string, mixed>
     */
    public static function toParty(array $tercero, ?IdType $fallbackType = null): array
    {
        $text = fn (string $key): ?string => is_scalar($tercero[$key] ?? null) && trim((string) $tercero[$key]) !== '' ? trim((string) $tercero[$key]) : null;
        $personType = PersonType::tryFrom((string) $text('person_type')) ?? PersonType::Natural;

        return [
            'identification_type' => IdType::fromDian($text('document_type')) ?? $fallbackType ?? ($personType === PersonType::Legal ? IdType::NIT : IdType::CC),
            'identification_number' => (string) $text('identification_number'),
            'verification_digit' => $text('verification_digit'),
            'person_type' => $personType,
            'name' => $text('name') ?? (string) $text('identification_number'),
            'first_name' => $text('first_name'),
            'middle_name' => $text('middle_name'),
            'first_surname' => $text('first_surname'),
            'second_surname' => $text('second_surname'),
            'business_name' => $text('business_name'),
            'address' => $text('address'),
            'phone' => $text('phone'),
            'mobile_phone' => $text('mobile_phone'),
            'email' => $text('email'),
            'website' => $text('website'),
            'department_code' => $text('department_code'),
            'municipality_code' => $text('municipality_code'),
            'tax_regime' => $text('tax_regime'),
            'is_taxpayer' => (bool) ($tercero['is_taxpayer'] ?? false),
            'is_active' => (bool) ($tercero['is_active'] ?? true),
        ];
    }

    /**
     * Party attributes as a Financiero save. The verification digit, the
     * display name and the active flag are Financiero's to set. The tax
     * regime is Financiero's id; the DIAN codes 48 and 49 are translated.
     *
     * @param  array<string, mixed>  $party
     * @param  string|null  $userDocument  who saves it
     */
    public static function toTercero(array $party, ?string $expectedFingerprint = null, ?string $userDocument = null): TercerosSave
    {
        $type = $party['identification_type'] ?? null;
        $type = $type instanceof IdType ? $type : IdType::tryFrom((string) $type);
        $personType = $party['person_type'] ?? null;
        $personType = $personType instanceof PersonType ? $personType : PersonType::tryFrom((string) $personType);

        $party['tax_regime'] = self::DIAN_REGIMES[(string) ($party['tax_regime'] ?? '')] ?? ($party['tax_regime'] ?? null);
        $same = [];

        foreach (self::SAME_KEYS as $key) {
            $same[Str::camel($key)] = $party[$key] ?? null;
        }

        return new TercerosSave(
            ...$same,
            documentType: $type?->dianCode(),
            personType: $personType?->value,
            isTaxpayer: $party['is_taxpayer'] ?? null,
            expectedFingerprint: $expectedFingerprint,
            userDocument: $userDocument,
        );
    }

    /**
     * The shared fields of a stored party, as attributes.
     *
     * @return array<string, mixed>
     */
    public static function shared(Party $party): array
    {
        return $party->only(Party::SHARED);
    }
}
