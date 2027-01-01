<?php

namespace App\Office\Services\Financiero\Bridge;

/**
 * A document's accounting voucher. A cycle above 0 books it again after a
 * reversal, which an old Financiero would answer as already booked.
 */
abstract readonly class VoucherMessage extends BridgeMessage
{
    public const array OUTCOMES = ['booked'];

    public const bool CAN_BE_SIMULATED = true;

    public static function capability(int $bookingCycle, bool $mayBeBooked = false): ?string
    {
        return static::CAPABILITY ?? ($bookingCycle > 0 ? 'booking_cycles' : null);
    }
}
