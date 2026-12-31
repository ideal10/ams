<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherMessage;

/**
 * An agreement payment (abono), with the years it finished paying and where the agreement stands after it.
 */
final readonly class AgreementPaymentVoucher extends VoucherMessage
{
    public const string TYPE = 'agreement_payment_voucher';

    public const string ENDPOINT = '/agreement-payment-voucher';

    /**
     * @param  list<array{fiscal_year: int, details: list<array<string, string>>}>  $settledAssessments
     * @param  array{total: string, paid_to_date: string, settled_to_date: string, is_final: bool}  $agreement
     */
    public function __construct(
        public int $paymentConsecutive,
        public int $bookingCycle,
        public int $agreementConsecutive,
        public ?string $cadastralCode,
        public ?string $payerIdentification,
        public string $amount,
        public string $paidOn,
        public string $concept,
        public string $paymentMethod,
        public ?string $debitAccount,
        public array $settledAssessments,
        public array $agreement,
        public ?string $userDocument = null,
    ) {}
}
