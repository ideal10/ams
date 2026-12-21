<?php

namespace App\Office\Services\Financiero\Bridge\Messages;

use App\Office\Services\Financiero\Bridge\VoucherReversalMessage;

/**
 * Undoes what a voided ICA declaration booked. In the contract it is an
 * `operation` of `ica_tax_posting`, whose example files have none of it yet.
 */
final readonly class IcaTaxPostingVoid extends VoucherReversalMessage
{
    public const string TYPE = IcaTaxPosting::TYPE;

    public const string ENDPOINT = IcaTaxPosting::ENDPOINT;

    public const ?string CAPABILITY = IcaTaxPosting::CAPABILITY;

    /**
     * @param  array{number: int|null, version: int, form_type: string, fiscal_year: int, period: int|null, income_code: string}  $declaration
     * @param  string|null  $reversesPostingKey  the key of the posting it undoes
     */
    public function __construct(
        public string $postingKey,
        public string $operation,
        public string $date,
        public string $tercero,
        public array $declaration,
        public ?string $reversesPostingKey,
        public ?string $reason,
        public ?string $userDocument = null,
    ) {}
}
