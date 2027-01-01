<?php

namespace App\Office\Services\Financiero\Bridge\Inbound;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Money\Money;

/**
 * The cash receipts Financiero collected for an AMS invoice, and their
 * annulments. A receipt pays the whole document or nothing: what was received
 * may differ from it only by the parts the message names.
 */
class CashReceipts
{
    /** Pesos an older release may send above the document, which can only be its own receipt fee. */
    public const int OLD_DESK_FEE_LIMIT = 100_000;

    /** What a document charges: whole pesos, not negative. */
    private const string DOCUMENT_AMOUNT_RULE = 'regex:/^\d{1,13}$/';

    /** Money of Financiero's cash desk, which may have cents. */
    private const string DESK_AMOUNT_RULE = 'regex:/^\d{1,13}(\.\d{1,2})?$/';

    public function __construct(
        private InboundMessages $messages,
        private InboundDocuments $documents,
        private FinancieroPostingRecorder $postings,
    ) {}

    public function record(Request $request): InboundAnswer
    {
        return $this->messages->handle($request, 'payment_receipt', FinancieroPostingOperation::VOUCHER, 'consecutive', function (array $body, FinancieroPosting $message): InboundAnswer {
            $receipt = Validator::validate($body, [
                'document_type' => ['required', InboundDocuments::TYPE_RULE],
                'consecutive' => 'required|integer|min:1',
                'amount' => ['required', self::DOCUMENT_AMOUNT_RULE],
                'received' => ['required', self::DESK_AMOUNT_RULE],
                'desk_fee' => ['required', self::DESK_AMOUNT_RULE],
                'adjustment' => 'present|nullable|array',
                'adjustment.kind' => 'required_with:adjustment|in:short,excess',
                'adjustment.amount' => ['required_with:adjustment', self::DESK_AMOUNT_RULE],
                'collected_on' => 'required|date_format:Y-m-d',
                'receipt_number' => 'required|integer|min:1',
                'allocation' => 'required|array|list',
                'allocation.*.fiscal_year' => 'required|integer',
                'allocation.*.concept' => ['required', Rule::in(YearAmounts::ALLOCATABLE)],
                'allocation.*.amount' => ['required', self::DOCUMENT_AMOUNT_RULE],
                'ip' => 'nullable|string|max:45',
            ]);

            $this->assertPartsAddUp($receipt);
            $document = $this->documents->locked($receipt['document_type'], (int) $receipt['consecutive']) ?? throw InboundRefusal::because('data.document_missing');

            if ($document->paid_at !== null) {
                throw $this->documents->paid($document);
            }

            // One collected before the annulment is delivered late: the money was received for a document in force, so paying it undoes the annulment.
            if ($document->isAnnulled() && $receipt['collected_on'] > LocalDate::of($document->annulled_at)) {
                throw InboundRefusal::because('data.document_annulled');
            }

            $this->assertPaysAll($document, $receipt);

            $recorded = PaymentReceipt::record(
                $document,
                MoneyFactory::ceilToMajorUnit($document->amount),
                $receipt['ip'] ?? null,
                financieroReceiptNumber: (int) $receipt['receipt_number'],
                allocation: $receipt['allocation'],
                message: $message,
                collectedOn: Carbon::parse($receipt['collected_on']),
            );

            return InboundAnswer::done('recorded', 'Pago registrado.', ['receipt_consecutive' => $recorded->consecutive], 201);
        });
    }

    public function reverse(Request $request): InboundAnswer
    {
        return $this->messages->handle($request, 'payment_receipt_reversal', FinancieroPostingOperation::VOUCHER_REVERSAL, 'consecutive', function (array $body, FinancieroPosting $message): InboundAnswer {
            $reversal = Validator::validate($body, [
                'receipt_key' => 'required|string',
                'receipt_number' => 'required|integer|min:1',
                'document_type' => ['required', InboundDocuments::TYPE_RULE],
                'consecutive' => 'required|integer|min:1',
                'reversed_on' => 'required|date_format:Y-m-d',
            ]);

            $original = $this->messages->undone($message, $reversal['receipt_key']);
            $document = $this->documents->locked($reversal['document_type'], (int) $reversal['consecutive']);
            $receipt = $original?->postable_id !== null
                ? PaymentReceipt::query()->whereKey($original->postable_id)->lockForUpdate()->firstOrFail()
                : $this->unkeyedReceipt($document, (int) $reversal['receipt_number'], mayLackNumber: $original === null);

            if ($receipt === null) {
                return InboundAnswer::nothingToReverse();
            }

            $isReversedNow = $receipt->reverse(Carbon::parse($reversal['reversed_on']));
            $message->pointTo($receipt);

            return InboundAnswer::reversed($isReversedNow, ['receipt_consecutive' => $receipt->consecutive]);
        });
    }

    /**
     * A receipt from a release before the contract. It has no key and may
     * carry Financiero's own fee inside its amount, or, for the invoice of an
     * agreement's payment, leave out the administrative charge. What it sent is
     * kept beside the document's amount, and tells its retry.
     *
     * @param  array{amount: int|float|string, ip?: string|null, financiero_receipt_number?: int|null, allocation?: list<array{fiscal_year: int, concept: string, amount: int|float|string}>|null}  $sent
     * @return array{PaymentReceipt, bool} the receipt, and whether it was recorded now
     */
    public function recordFromOldRelease(string $documentType, int $consecutive, array $sent, ?string $ip): array
    {
        return DB::transaction(function () use ($documentType, $consecutive, $sent, $ip): array {
            $document = $this->documents->locked($documentType, $consecutive) ?? throw InboundRefusal::because('data.document_missing');
            $total = MoneyFactory::fromDecimalString((string) $sent['amount']);
            $number = isset($sent['financiero_receipt_number']) ? (int) $sent['financiero_receipt_number'] : null;

            if ($document->paid_at !== null) {
                return [$this->sameReceipt($document, $total, $number) ?? throw $this->documents->paid($document), false];
            }

            if ($document->isAnnulled()) {
                throw InboundRefusal::because('data.document_annulled');
            }

            if (isset($sent['allocation'])) {
                $this->assertSettlesEveryYear($document, $total, $sent['allocation']);
            }

            $amount = MoneyFactory::ceilToMajorUnit($document->amount);
            $difference = $total->subtract($amount);
            $this->assertDifferenceIsExplained($document, $amount, $difference);

            $receipt = PaymentReceipt::record($document, $amount, $sent['ip'] ?? $ip, financieroReceiptNumber: $number, allocation: $sent['allocation'] ?? null);

            $this->postings->latest($receipt, FinancieroPostingOperation::VOUCHER)->update(['payload' => [
                'amount' => MoneyFactory::toDecimalString($total),
                'desk_fee' => MoneyFactory::toDecimalString($difference->isPositive() ? $difference : MoneyFactory::zero()),
                'shortfall' => MoneyFactory::toDecimalString($difference->isNegative() ? $difference->absolute() : MoneyFactory::zero()),
            ]]);

            return [$receipt, true];
        }, attempts: 3);
    }

    /**
     * What was received is the document, plus Financiero's own fee, minus what
     * was missing or plus what was too much.
     *
     * @param  array<string, mixed>  $receipt
     */
    private function assertPartsAddUp(array $receipt): void
    {
        $money = fn (int|string $amount): Money => MoneyFactory::fromDecimalString((string) $amount);
        $adjustment = $receipt['adjustment'] ?? null;
        $expected = $money($receipt['amount'])->add($money($receipt['desk_fee']));

        if ($adjustment !== null) {
            $expected = $adjustment['kind'] === 'short' ? $expected->subtract($money($adjustment['amount'])) : $expected->add($money($adjustment['amount']));
        }

        if (! $expected->equals($money($receipt['received']))) {
            throw InboundRefusal::because('data.amount_mismatch');
        }
    }

    /**
     * The receipt pays the whole document, split as the document is.
     *
     * @param  array<string, mixed>  $receipt
     */
    private function assertPaysAll(Invoice|AuthorizedInvoice $document, array $receipt): void
    {
        $amount = MoneyFactory::ceilToMajorUnit($document->amount);

        if (! $amount->equals(MoneyFactory::fromDecimalString((string) $receipt['amount']))) {
            throw InboundRefusal::because('data.amount_mismatch', 'El documento es de $'.MoneyFactory::toWholeUnitDecimalString($amount).", no de \${$receipt['amount']}.");
        }

        $allocated = [];

        foreach ($receipt['allocation'] as $line) {
            $part = "{$line['fiscal_year']} {$line['concept']}";
            $allocated[$part] = ($allocated[$part] ?? MoneyFactory::zero())->add(MoneyFactory::fromDecimalString((string) $line['amount']));
        }

        $owed = [];

        foreach ($this->yearsOf($document) as $year) {
            foreach (YearAmounts::componentsOf($year) as $concept => $pesos) {
                $owed["{$year['fiscal_year']} {$concept}"] = MoneyFactory::fromDecimalString((string) $pesos);
            }
        }

        foreach ($allocated + $owed as $part => $unused) {
            if (! ($allocated[$part] ?? MoneyFactory::zero())->equals($owed[$part] ?? MoneyFactory::zero())) {
                throw InboundRefusal::because('data.amount_mismatch', 'El reparto por vigencias y conceptos no es el del documento.');
            }
        }
    }

    /**
     * The split of an older release adds up to what it sent and to each year of
     * the document. It may move a peso between a year's concepts, as its own
     * rounding does.
     *
     * @param  list<array{fiscal_year: int, concept: string, amount: int|float|string}>  $allocation
     */
    private function assertSettlesEveryYear(Invoice|AuthorizedInvoice $document, Money $total, array $allocation): void
    {
        $allocated = [];

        foreach ($allocation as $line) {
            $allocated[(int) $line['fiscal_year']] = ($allocated[(int) $line['fiscal_year']] ?? MoneyFactory::zero())->add(MoneyFactory::fromDecimalString((string) $line['amount']));
        }

        $owed = array_column($this->yearsOf($document), 'total', 'fiscal_year');
        $isSettled = array_diff_key($allocated, $owed) === [] && array_diff_key($owed, $allocated) === [];

        foreach ($isSettled ? $owed : [] as $year => $pesos) {
            $isSettled = $isSettled && $allocated[$year]->equals(MoneyFactory::fromDecimalString((string) $pesos));
        }

        if (! $isSettled || ! array_reduce($allocated, fn (Money $sum, Money $amount): Money => $sum->add($amount), MoneyFactory::zero())->equals($total)) {
            throw $this->mismatch('allocation', 'El reparto debe sumar el valor recibido y pagar completa cada vigencia del documento.');
        }
    }

    private function assertDifferenceIsExplained(Invoice|AuthorizedInvoice $document, Money $amount, Money $difference): void
    {
        // The abono screen sends the sum of the years, each rounded on its own, without the charge.
        $mayLack = $document instanceof AuthorizedInvoice
            ? ($document->administrative_charge ?? MoneyFactory::zero())->add(MoneyFactory::fromDecimalString((string) count($document->years ?? [])))
            : MoneyFactory::zero();
        $mayExceed = MoneyFactory::fromDecimalString((string) self::OLD_DESK_FEE_LIMIT);

        if ($difference->absolute()->greaterThan($difference->isNegative() ? $mayLack : $mayExceed)) {
            throw $this->mismatch('amount', 'El valor recibido no corresponde al documento, que es de $'.MoneyFactory::toWholeUnitDecimalString($amount).'.');
        }
    }

    /**
     * The document's standing receipt, when what comes now is the retry of it
     * after a lost answer.
     */
    private function sameReceipt(Invoice|AuthorizedInvoice $document, Money $total, ?int $number): ?PaymentReceipt
    {
        return PaymentReceipt::query()
            ->whereMorphedTo('payable', $document)
            ->whereNull('reversed_at')
            ->where('financiero_receipt_number', $number)
            ->get()
            ->first(function (PaymentReceipt $receipt) use ($total): bool {
                $sent = $this->postings->latest($receipt, FinancieroPostingOperation::VOUCHER)?->payload['amount'] ?? null;

                // One from before this was kept has as its amount what was sent.
                return $total->equals($sent === null ? $receipt->amount : MoneyFactory::fromDecimalString((string) $sent));
            });
    }

    /**
     * The receipt a reversal means when no message of its key was applied: the
     * one with its number, or the document's only one when an older release,
     * which gave none, recorded it. Any other receipt was collected apart and
     * must stand.
     *
     * @param  bool  $mayLackNumber  false when its message came and was refused, so no receipt without a number is it
     *
     * @throws InboundRefusal
     */
    private function unkeyedReceipt(Invoice|AuthorizedInvoice|null $document, int $number, bool $mayLackNumber): ?PaymentReceipt
    {
        if ($document === null) {
            return null;
        }

        $receipts = PaymentReceipt::query()->whereMorphedTo('payable', $document)->orderByDesc('consecutive')->lockForUpdate()->get();
        $standing = $receipts->whereNull('reversed_at');
        $numbered = $standing->firstWhere('financiero_receipt_number', $number) ?? $receipts->firstWhere('financiero_receipt_number', $number);

        if ($numbered !== null || ! $mayLackNumber || $standing->whereNull('financiero_receipt_number')->isEmpty()) {
            return $numbered;
        }

        return $standing->count() === 1 ? $standing->first() : throw InboundRefusal::because('data.receipt_ambiguous');
    }

    /**
     * @return list<array<string, int|string|null>>
     */
    private function yearsOf(Invoice|AuthorizedInvoice $document): array
    {
        try {
            return $document->yearAmounts();
        } catch (PropertyTaxCalculationException $e) {
            throw InboundRefusal::because('data.amount_mismatch', $e->getMessage());
        }
    }

    /**
     * With the key older releases read the refusal of a field from.
     */
    private function mismatch(string $field, string $message): InboundRefusal
    {
        return InboundRefusal::because('data.amount_mismatch', $message, ['errors' => [$field => [$message]]]);
    }
}
