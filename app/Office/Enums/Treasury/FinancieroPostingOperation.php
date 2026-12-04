<?php

namespace App\Office\Enums\Treasury;

/**
 * What a Financiero posting books: the accounting voucher of a payment or
 * settlement, its reversal, or a booking Financiero exposes no endpoint for,
 * which staff do by hand.
 */
enum FinancieroPostingOperation: string
{
    case VOUCHER = 'voucher';
    case VOUCHER_REVERSAL = 'voucher_reversal';
    case MANUAL_BOOKING = 'manual_booking';

    public function label(): string
    {
        return match ($this) {
            self::VOUCHER => 'Comprobante',
            self::VOUCHER_REVERSAL => 'Reversión de comprobante',
            self::MANUAL_BOOKING => 'Registro manual',
        };
    }
}
