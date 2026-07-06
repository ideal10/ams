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

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::RC => 'id_type.rc',
                self::TI => 'id_type.ti',
                self::CC => 'id_type.cc',
                self::TE => 'id_type.te',
                self::CE => 'id_type.ce',
                self::NIT => 'id_type.nit',
                self::PP => 'id_type.pp',
                self::PEP => 'id_type.pep',
                self::DIE => 'id_type.die',
                self::NUIP => 'id_type.nuip',
                self::FOREIGN_NIT => 'id_type.foreign_nit',
                self::BLANK => 'id_type.blank',
            ],
            'igac' => [
                self::RC => 'R',
                self::TI => 'T',
                self::CC => 'C',
                self::CE => 'E',
                self::NIT => 'N',
                self::PP => 'P',
                self::NUIP => 'U',
            ],
        ];
    }
};
