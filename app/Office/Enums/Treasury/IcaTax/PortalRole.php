<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * Who a Counter user is to a taxpayer, and so who signs on the Counter: the
 * taxpayer itself (a person filing his own return), its legal
 * representative, or its accountant (who co-signs when the law asks).
 */
enum PortalRole: string
{
    case TAXPAYER = 'taxpayer';
    case LEGAL_REPRESENTATIVE = 'legal_representative';
    case ACCOUNTANT = 'accountant';

    public function label(): string
    {
        return match ($this) {
            self::TAXPAYER => 'Contribuyente',
            self::LEGAL_REPRESENTATIVE => 'Representante legal',
            self::ACCOUNTANT => 'Contador o revisor fiscal',
        };
    }
}
