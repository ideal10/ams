<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherReversalMessage;

/**
 * Undoes an exoneration's or an exemption's voucher.
 */
final readonly class ExemptionVoucherReversal extends VoucherReversalMessage
{
    public const string TYPE = 'exemption_voucher_reversal';

    public const string ENDPOINT = '/exemption-voucher-reversal';

    public function __construct(
        public string $kind,
        public int $exemptionConsecutive,
        public int $bookingCycle,
        public ?string $userDocument = null,
    ) {}
}
