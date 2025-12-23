<?php

namespace App\Enums;

use App\Traits\HasEnumMaps;

enum IdentificationType : string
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

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::RC => 'identification_type.rc',
                self::TI => 'identification_type.ti',
                self::CC => 'identification_type.cc',
                self::TE => 'identification_type.te',
                self::CE => 'identification_type.ce',
                self::NIT => 'identification_type.nit',
                self::PP => 'identification_type.pp',
                self::PEP => 'identification_type.pep',
                self::DIE => 'identification_type.die',
                self::NUIP => 'identification_type.nuip',
                self::FOREIGN_NIT => 'identification_type.foreign_nit',
            ],
            'igac' => [
                self::RC => 'R',
                self::TI => 'T',
                self::CC => 'C',
                self::CE => 'E',
                self::NIT => 'N',
                self::PP => 'P',
                self::NUIP => 'U',
            ]
        ];
    }
};
