<?php

namespace App\Private\Enums\Treasury\PropertyTax;

use App\Traits\HasEnumMaps;

/**
 * The two legacy flows that end a fiscal year's property tax debt by
 * administrative act: an exoneración (a temporary benefit granted, e.g. by
 * acuerdo municipal) and an exento (a property excluded from the tax). They
 * behave the same; only their label and Financiero voucher type differ.
 */
enum ExemptionKind: string
{
    use HasEnumMaps;

    case EXONERATION = 'exoneration';
    case EXEMPTION = 'exemption';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::EXONERATION->value => 'Exoneración',
                self::EXEMPTION->value => 'Exento',
            ],
            'voucher_types' => [
                self::EXONERATION->value => 32,
                self::EXEMPTION->value => 33,
            ],
        ];
    }

    public function label(): string
    {
        return $this->map('labels');
    }

    /**
     * The Financiero `comprobante_cab.tipo_comp` the legacy screens posted.
     */
    public function voucherType(): int
    {
        return $this->map('voucher_types');
    }
}
