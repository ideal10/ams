<?php

namespace App\Office\Enums\Treasury;

/**
 * What a Financiero posting is about: the accounting voucher of a payment or
 * settlement, its reversal, a booking Financiero exposes no endpoint for,
 * which staff do by hand, the copy Financiero keeps of an invoice, or the
 * audit line of a payroll sheet.
 */
enum FinancieroPostingOperation: string
{
    case VOUCHER = 'voucher';
    case VOUCHER_REVERSAL = 'voucher_reversal';
    case MANUAL_BOOKING = 'manual_booking';
    case SYNC = 'sync';
    case AUDIT = 'audit';

    public function label(): string
    {
        return match ($this) {
            self::VOUCHER => 'Comprobante',
            self::VOUCHER_REVERSAL => 'Reversión de comprobante',
            self::MANUAL_BOOKING => 'Registro manual',
            self::SYNC => 'Copia de la factura',
            self::AUDIT => 'Auditoría',
        };
    }
}
