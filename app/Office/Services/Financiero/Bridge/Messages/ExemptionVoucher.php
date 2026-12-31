<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherMessage;

/**
 * An exoneration or an exemption, by `kind`.
 */
final readonly class ExemptionVoucher extends VoucherMessage
{
    public const string TYPE = 'exemption_voucher';

    public const string ENDPOINT = '/exemption-vouchers';

    /**
     * @param  list<array{fiscal_year: int, details: list<array<string, string>>}>  $assessments
     */
    public function __construct(
        public string $kind,
        public int $voucherType,
        public int $exemptionConsecutive,
        public int $bookingCycle,
        public ?string $cadastralCode,
        public ?string $ownerIdentification,
        public string $date,
        public string $amount,
        public array $assessments,
        public ?string $userDocument = null,
    ) {}
}
