<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherReversalMessage;

/**
 * Undoes an agreement payment's voucher and the receipts it created.
 */
final readonly class AgreementPaymentVoucherReversal extends VoucherReversalMessage
{
    public const string TYPE = 'agreement_payment_voucher_reversal';

    public const string ENDPOINT = '/agreement-payment-voucher-reversal';

    public function __construct(
        public int $paymentConsecutive,
        public int $bookingCycle,
        public ?string $userDocument = null,
    ) {}
}
