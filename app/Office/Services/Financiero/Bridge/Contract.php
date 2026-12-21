<?php

namespace App\Office\Services\Financiero\Bridge;

use App\Office\Services\Financiero\Bridge\Messages\AgreementPaymentVoucher;
use App\Office\Services\Financiero\Bridge\Messages\AgreementPaymentVoucherReversal;
use App\Office\Services\Financiero\Bridge\Messages\ElectronicPaymentVoucher;
use App\Office\Services\Financiero\Bridge\Messages\ElectronicPaymentVoucherReversal;
use App\Office\Services\Financiero\Bridge\Messages\ExemptionVoucher;
use App\Office\Services\Financiero\Bridge\Messages\ExemptionVoucherReversal;
use App\Office\Services\Financiero\Bridge\Messages\ForgivenessVoucher;
use App\Office\Services\Financiero\Bridge\Messages\ForgivenessVoucherReversal;
use App\Office\Services\Financiero\Bridge\Messages\IcaElectronicPaymentVoucher;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPosting;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPostingReceipt;
use App\Office\Services\Financiero\Bridge\Messages\InvoiceSync;
use App\Office\Services\Financiero\Bridge\Messages\InvoiceSyncDeleted;
use App\Office\Services\Financiero\Bridge\Messages\PayrollSheetAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * What AMS and Financiero agreed on: the version, the headers, the content
 * hash and the messages. The example files in
 * `tests/Fixtures/FinancieroBridge/v1` are the contract itself, byte for byte
 * the same in both repositories; changing one means changing both copies and
 * the digest.
 *
 * A Financiero from before the contract is called "contract 0": it answers
 * without the envelope (see `BridgeAnswer`).
 */
final class Contract
{
    public const int VERSION = 1;

    /** `digest` of the example files' `manifest.json`. */
    public const string EXAMPLES_DIGEST = '14f8698d7df5cc6f42ffc8e7c8f70971874e01b3fe94658be86b2a39a52df30c';

    /** What a message waits for when an old Financiero lacks its endpoint: any Financiero that speaks the contract. */
    public const string SPOKEN = 'contract';

    /** @var list<string> What AMS can take from Financiero, which reads it in AMS's health. */
    public const array CAPABILITIES = ['receipt_keys', 'live_debt', 'authorized_invoices', 'receipt_reversal_by_key'];

    /** @var list<class-string<BridgeMessage>> The messages AMS sends. */
    public const array MESSAGES = [
        InvoiceSync::class,
        InvoiceSyncDeleted::class,
        ElectronicPaymentVoucher::class,
        ElectronicPaymentVoucherReversal::class,
        IcaElectronicPaymentVoucher::class,
        AgreementPaymentVoucher::class,
        AgreementPaymentVoucherReversal::class,
        ForgivenessVoucher::class,
        ForgivenessVoucherReversal::class,
        ExemptionVoucher::class,
        ExemptionVoucherReversal::class,
        PayrollSheetAudit::class,
        IcaTaxPosting::class,
        IcaTaxPostingReceipt::class,
    ];

    /**
     * @param  string|null  $key  the message's idempotency key; none on reads
     * @param  string|null  $correlationId  the same on every retry of a message; a new one when it has none
     * @return array<string, string>
     */
    public static function headers(?string $key = null, ?string $correlationId = null): array
    {
        return [
            'X-Bridge-Contract' => (string) self::VERSION,
            'X-Correlation-Id' => $correlationId ?? (string) Str::ulid(),
            ...($key === null ? [] : ['Idempotency-Key' => $key]),
        ];
    }

    /**
     * Whether whoever calls AMS speaks the contract. A Financiero from before
     * it sends no version, and may still send amounts with cents.
     */
    public static function isSpokenBy(Request $request): bool
    {
        return $request->hasHeader('X-Bridge-Contract');
    }

    /**
     * What tells two contents under one key apart. `user_document` is left
     * out: a retry may name another person.
     *
     * @param  array<string, mixed>  $body
     */
    public static function hash(array $body): string
    {
        unset($body['user_document']);

        return hash('sha256', json_encode(
            self::canonical($body),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * @param  string|null  $type  a message's `TYPE`
     * @return class-string<BridgeMessage>|null
     */
    public static function message(?string $type): ?string
    {
        foreach (self::MESSAGES as $message) {
            if ($message::TYPE === $type) {
                return $message;
            }
        }

        return null;
    }

    private static function canonical(mixed $value): mixed
    {
        if (is_float($value)) {
            throw new InvalidArgumentException('Bridge amounts and rates travel as strings, never as floats.');
        }

        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::canonical(...), $value);
    }
}
