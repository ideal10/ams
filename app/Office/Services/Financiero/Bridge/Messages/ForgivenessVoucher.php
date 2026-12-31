<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherMessage;

/**
 * A forgiveness (prescripción).
 */
final readonly class ForgivenessVoucher extends VoucherMessage
{
    public const string TYPE = 'forgiveness_voucher';

    public const string ENDPOINT = '/forgiveness-vouchers';

    /**
     * @param  list<array{fiscal_year: int, details: list<array<string, string>>}>  $assessments
     */
    public function __construct(
        public int $forgivenessConsecutive,
        public int $bookingCycle,
        public ?string $cadastralCode,
        public ?string $ownerIdentification,
        public string $date,
        public string $amount,
        public array $assessments,
        public ?string $userDocument = null,
    ) {}
}
