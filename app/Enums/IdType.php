<?php

namespace App\Enums;

use App\Traits\HasEnumMaps;

enum IdType: string
{
    use HasEnumMaps;

    case RC = 'rc'; // Registro civil
    case TI = 'ti'; // Tarjeta de identidad
    case CC = 'cc'; // Cedula de ciudadania
    case TE = 'te'; // Tarjeta de extranjeria
    case CE = 'ce'; // Cedula de extranjeria
    case NIT = 'nit'; // NIT Numero de identificacion tributaria
    case PP = 'pp'; // Pasaporte
    case PEP = 'pep'; // Permiso especial de permanencia
    case DIE = 'die'; // Documento de identidad extranjero
    case NUIP = 'nuip'; // NUIP Numero unico de identificacion personal
    case FOREIGN_NIT = 'foreign_nit'; // NIT extranjero
    case BLANK = 'x'; // Blank/unknown IGAC placeholder (no valid document)

    /**
     * Resolve an IGAC document type code, or null when the code is unknown.
     */
    public static function fromIgac(?string $code): ?self
    {
        return self::tryFromMapped('igac', strtoupper(trim((string) $code)));
    }

    /**
     * Resolve a Financiero `terceros.tipodoc` (the DIAN document type code),
     * or null when the code is unknown.
     */
    public static function fromDian(?string $code): ?self
    {
        return self::tryFromMapped('dian', trim((string) $code));
    }

    /**
     * The DIAN document type code Financiero stores in `terceros.tipodoc`,
     * or null for a type it has no code for (the IGAC placeholder).
     */
    public function dianCode(): ?string
    {
        return static::maps()['dian'][$this->value] ?? null;
    }

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::RC->value => 'id_type.rc',
                self::TI->value => 'id_type.ti',
                self::CC->value => 'id_type.cc',
                self::TE->value => 'id_type.te',
                self::CE->value => 'id_type.ce',
                self::NIT->value => 'id_type.nit',
                self::PP->value => 'id_type.pp',
                self::PEP->value => 'id_type.pep',
                self::DIE->value => 'id_type.die',
                self::NUIP->value => 'id_type.nuip',
                self::FOREIGN_NIT->value => 'id_type.foreign_nit',
                self::BLANK->value => 'id_type.blank',
            ],
            'igac' => [
                self::RC->value => 'R',
                self::TI->value => 'T',
                self::CC->value => 'C',
                self::CE->value => 'E',
                self::NIT->value => 'N',
                self::PP->value => 'P',
                self::NUIP->value => 'U',
                self::BLANK->value => 'X',
            ],
            'dian' => [
                self::RC->value => '11',
                self::TI->value => '12',
                self::CC->value => '13',
                self::TE->value => '21',
                self::CE->value => '22',
                self::NIT->value => '31',
                self::PP->value => '41',
                self::DIE->value => '42',
                self::PEP->value => '47',
                self::FOREIGN_NIT->value => '50',
                self::NUIP->value => '91',
            ],
        ];
    }
};
