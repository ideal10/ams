<?php

namespace App\Office\Enums\Treasury\Ledger;

/**
 * What happened to a payment or document that the treasury ledger must record
 * (see `LedgerOutbox`). Each kind is undone by its reversal.
 */
enum LedgerEventKind: string
{
    case CHARGE = 'charge';
    case CHARGE_REVERSAL = 'charge_reversal';
    case PAYMENT = 'payment';
    case PAYMENT_REVERSAL = 'payment_reversal';
    case SETTLEMENT = 'settlement';
    case SETTLEMENT_REVERSAL = 'settlement_reversal';
}
