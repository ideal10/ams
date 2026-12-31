<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherReversalMessage;

/**
 * Undoes a gateway payment's voucher, property tax and ICA alike.
 */
final readonly class ElectronicPaymentVoucherReversal extends VoucherReversalMessage
{
    public const string TYPE = 'electronic_payment_voucher_reversal';

    public const string ENDPOINT = '/electronic-payment-voucher-reversal';

    public const ?string CAPABILITY = 'electronic_reversal';

    public function __construct(
        public string $electronicPaymentId,
        public int $bookingCycle,
        public ?string $userDocument = null,
    ) {}
}
