<?php

namespace App\Office\Enums\Treasury\Ledger;

/**
 * What a treasury transaction records. Charges increase what the taxpayer
 * owes; payments and settlements reduce it; a reversal undoes an earlier
 * transaction line by line; an adjustment corrects a balance by hand.
 */
enum TransactionKind: string
{
    case CHARGE = 'charge';
    case PAYMENT = 'payment';
    case SETTLEMENT = 'settlement';
    case REVERSAL = 'reversal';
    case ADJUSTMENT = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::CHARGE => 'Cargo',
            self::PAYMENT => 'Pago',
            self::SETTLEMENT => 'Extinción sin pago',
            self::REVERSAL => 'Reversión',
            self::ADJUSTMENT => 'Ajuste',
        };
    }
}
