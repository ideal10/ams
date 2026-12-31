<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherMessage;

/**
 * A gateway payment of one installment of an ICA liquidation kept in Financiero.
 */
final readonly class IcaElectronicPaymentVoucher extends VoucherMessage
{
    public const string TYPE = 'ica_electronic_payment_voucher';

    public const string ENDPOINT = '/ica-electronic-payment-voucher';

    public function __construct(
        public string $electronicPaymentId,
        public int $bookingCycle,
        public ?string $paymentProvider,
        public int $idIndustria,
        public int $installment,
        public string $amount,
        public string $paidOn,
        public ?string $debitAccount,
        public ?string $userDocument = null,
    ) {}
}
