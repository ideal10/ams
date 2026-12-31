<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherMessage;

/**
 * A gateway payment of a property tax document, with what each year's concepts received.
 */
final readonly class ElectronicPaymentVoucher extends VoucherMessage
{
    public const string TYPE = 'electronic_payment_voucher';

    public const string ENDPOINT = '/electronic-payment-voucher';

    /**
     * @param  list<array{fiscal_year: int, details: list<array<string, string>>}>  $assessments
     */
    public function __construct(
        public string $electronicPaymentId,
        public int $bookingCycle,
        public string $payableType,
        public int $payableConsecutive,
        public ?string $cadastralCode,
        public ?string $payerIdentification,
        public ?string $paymentProvider,
        public string $amount,
        public string $paidOn,
        public ?string $debitAccount,
        public string $administrativeCharge,
        public array $assessments,
        public ?string $userDocument = null,
    ) {}
}
