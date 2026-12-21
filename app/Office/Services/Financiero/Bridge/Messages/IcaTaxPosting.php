<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherMessage;

/**
 * What a filed ICA declaration books: its accrual or, for a correction, the
 * adjustment by the difference with the version it replaces. Its void is
 * `IcaTaxPostingVoid`, and the payment of its slips `IcaTaxPostingReceipt`.
 */
final readonly class IcaTaxPosting extends VoucherMessage
{
    public const string TYPE = 'ica_tax_posting';

    public const string ENDPOINT = '/ica-tax-posting';

    public const ?string CAPABILITY = 'ica_tax_posting';

    public const string ACCRUAL = 'accrual';

    public const string ADJUSTMENT = 'adjustment';

    /**
     * @param  string  $postingKey  the posting's idempotency key, by which Financiero names the document and its booking cycle
     * @param  self::ACCRUAL|self::ADJUSTMENT  $operation
     * @param  array{number: int|null, version: int, form_type: string, fiscal_year: int, period: int|null, income_code: string}  $declaration
     * @param  int|null  $replacesNumber  the number of the version an adjustment corrects
     * @param  list<array{code: string|null, amount: string, label: string}>  $lines  signed, per Financiero concept code
     */
    public function __construct(
        public string $postingKey,
        public string $operation,
        public string $date,
        public string $tercero,
        public array $declaration,
        public ?int $replacesNumber,
        public array $lines,
        public string $roundingAdjustment,
        public string $favorBalance,
        public string $total,
        public ?string $userDocument = null,
    ) {}
}
