<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherReversalMessage;

/**
 * Undoes a forgiveness's voucher.
 */
final readonly class ForgivenessVoucherReversal extends VoucherReversalMessage
{
    public const string TYPE = 'forgiveness_voucher_reversal';

    public const string ENDPOINT = '/forgiveness-voucher-reversal';

    public function __construct(
        public int $forgivenessConsecutive,
        public int $bookingCycle,
        public ?string $userDocument = null,
    ) {}
}
