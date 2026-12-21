<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherMessage;

/**
 * The cash receipt of a paid ICA payment slip.
 */
final readonly class IcaTaxPostingReceipt extends VoucherMessage
{
    public const string TYPE = 'ica_tax_posting_receipt';

    public const string ENDPOINT = IcaTaxPosting::ENDPOINT;

    public const ?string CAPABILITY = IcaTaxPosting::CAPABILITY;

    /**
     * @param  array{number: int|null, version: int, form_type: string, fiscal_year: int, period: int|null, income_code: string}  $declaration
     * @param  array{number: int, installment: int|null}  $slip
     * @param  list<array{code: string|null, amount: string, label: string}>  $lines  per Financiero concept code; they add up to the total
     */
    public function __construct(
        public string $postingKey,
        public string $operation,
        public string $date,
        public string $tercero,
        public array $declaration,
        public array $slip,
        public ?string $debitAccount,
        public array $lines,
        public string $roundingAdjustment,
        public string $total,
        public ?string $userDocument = null,
    ) {}
}
