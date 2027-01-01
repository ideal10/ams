<?php

namespace App\Office\Services\Treasury\Financiero\Comparison;

use App\Office\Enums\Treasury\FinancieroDifferenceKind;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Money\Money;

/**
 * What AMS sent to be booked against Financiero's registry of it, and the
 * books behind it: staff there may have annulled or changed a voucher.
 *
 * What is booked by hand, or was refused, is not compared: staff already have
 * it in front of them. But one refused as already reversed is, since only
 * approving it here books it again.
 */
class BookingComparison extends Comparison
{
    /** @var list<class-string<Model>> What AMS books, and undoes. */
    private const array DOCUMENTS = [ElectronicPayment::class, AgreementPayment::class, Forgiveness::class, Exemption::class, Declaration::class, PaymentSlip::class];

    private const string ICA_PAYMENT = 'ica_electronic_payment';

    /** The types of those documents in the registry. */
    private const array TYPES = ['electronic_payment', self::ICA_PAYMENT, 'agreement_payment', 'forgiveness', 'exoneration', 'exemption', 'ica_tax_declaration', 'ica_tax_payment_slip'];

    /** The audit lines of Human Resources, which are of no voucher. */
    private const string PAYROLL_SHEET = 'payroll_sheet';

    public function kinds(): array
    {
        return [
            FinancieroDifferenceKind::BOOKING_MISSING,
            FinancieroDifferenceKind::BOOKING_REVERSED_ONLY_THERE,
            FinancieroDifferenceKind::BOOKING_ACTIVE_AFTER_REVERSAL,
            FinancieroDifferenceKind::BOOKING_AMOUNT,
            FinancieroDifferenceKind::DEBIT_NOT_RECEIPT,
        ];
    }

    public function differences(?string $from = null): iterable
    {
        ['active' => $active, 'latest' => $latest] = $this->registry();

        foreach (self::DOCUMENTS as $model) {
            foreach ($model::query()->lazyById(500)->chunk(500) as $documents) {
                $postings = $this->postingsOf($documents->collect());

                foreach ($documents as $document) {
                    $key = $this->keyOf($document);
                    $booking = $active[$key] ?? null;
                    unset($active[$key]);

                    // One with no posting was never sent, unless AMS comes from a backup of before it was.
                    if (($postings->has($document->getKey()) || $booking !== null) && ! self::isBefore($from, $document->getAttribute('created_at'))) {
                        yield from $this->compare($document, $postings->get($document->getKey(), collect()), $booking, $latest[$key] ?? null);
                    }
                }
            }
        }

        foreach ($active as $booking) {
            if (self::isBefore($from, $booking['booked_on'])) {
                continue;
            }

            if (in_array($booking['document_type'], self::TYPES, true)) {
                yield $this->found(FinancieroDifferenceKind::BOOKING_ACTIVE_AFTER_REVERSAL, null, $booking);
            } elseif (! self::isSame($booking['debit'], $booking['credit'])) {
                yield $this->found(FinancieroDifferenceKind::BOOKING_AMOUNT, null, $booking);
            }
        }
    }

    /**
     * @param  Collection<int, FinancieroPosting>  $postings  the document's, by booking cycle
     * @param  array<string, mixed>|null  $booking  the one that counts in Financiero
     * @param  array<string, mixed>|null  $latest  the last one Financiero knows of, whatever became of it
     * @return iterable<FoundDifference>
     */
    private function compare(Model $document, Collection $postings, ?array $booking, ?array $latest): iterable
    {
        ['type' => $type, 'number' => $number] = $this->nameOf($document);

        if ($this->leaves($type, $number, $document->getAttribute('updated_at'), $postings)) {
            return;
        }

        $voucher = $postings->last(fn (FinancieroPosting $posting): bool => $posting->operation === FinancieroPostingOperation::VOUCHER);
        $reversal = $postings->last(fn (FinancieroPosting $posting): bool => $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL
            && $posting->booking_cycle >= ($voucher->booking_cycle ?? 0));
        $amount = self::amountOf($document);
        $ams = [
            'amount' => match (true) {
                $amount === null => null,
                // An imported return may have cents, and a correction books the difference with it.
                $document instanceof Declaration, $document instanceof PaymentSlip => MoneyFactory::toDecimalString($amount),
                default => MoneyFactory::toWholeUnitDecimalString($amount),
            },
            'booking_cycle' => $voucher->booking_cycle ?? $reversal->booking_cycle ?? null,
            'standing' => self::stands($document),
        ];

        if (! $ams['standing']) {
            $isLeftToStaff = in_array($reversal?->status, [FinancieroPostingStatus::FAILED, FinancieroPostingStatus::MANUAL_REQUIRED], true);

            if ($booking !== null && ! $isLeftToStaff) {
                yield $this->found(FinancieroDifferenceKind::BOOKING_ACTIVE_AFTER_REVERSAL, $ams, $booking, $number);
            }

            return;
        }

        if ($voucher?->isRebookable() !== true || $reversal !== null) {
            return;
        }

        if ($booking === null) {
            // Reversed or annulled in this cycle, or never booked in it.
            $isReversedThere = $latest !== null && $latest['booking_cycle'] >= $voucher->booking_cycle;

            yield new FoundDifference(
                $isReversedThere ? FinancieroDifferenceKind::BOOKING_REVERSED_ONLY_THERE : FinancieroDifferenceKind::BOOKING_MISSING,
                $type,
                $number,
                $ams,
                $latest,
            );

            return;
        }

        yield from $this->compareAmounts($document, $ams, $booking, $number);
    }

    /**
     * What collects money books what AMS says was paid, all of it in the
     * account of the money. A settlement books what is written off, without
     * the interest, which only Financiero works out. An ICA return books each
     * of its lines, credits too, so its entries are not of its total.
     *
     * @param  array<string, mixed>  $ams
     * @param  array<string, mixed>  $booking
     * @return iterable<FoundDifference>
     */
    private function compareAmounts(Model $document, array $ams, array $booking, string $number): iterable
    {
        $collects = $document instanceof ElectronicPayment || $document instanceof AgreementPayment || $document instanceof PaymentSlip;
        $expected = $collects || $document instanceof Declaration ? $ams['amount'] : $booking['amount'];
        $entries = $document instanceof Declaration ? $booking['debit'] : $booking['amount'];

        // One from before the registry may not say for how much it was.
        if ($booking['amount'] === null) {
            return;
        }

        if (! self::isSame($booking['amount'], $expected)) {
            yield $this->found(FinancieroDifferenceKind::BOOKING_AMOUNT, $ams, $booking, $number);
        } elseif (! self::isSame($booking['debit'], $entries) || ! self::isSame($booking['credit'], $entries)) {
            yield $this->found($collects ? FinancieroDifferenceKind::DEBIT_NOT_RECEIPT : FinancieroDifferenceKind::BOOKING_AMOUNT, $ams, $booking, $number);
        }
    }

    /**
     * Financiero's registry by document: its booking that counts, if any, and
     * its last one.
     *
     * @return array{active: array<string, array<string, mixed>>, latest: array<string, array<string, mixed>>}
     */
    private function registry(): array
    {
        $active = $latest = [];

        foreach ($this->records->pages('bookings') as ['items' => $items]) {
            foreach ($items as $booking) {
                if ($booking['document_type'] === self::PAYROLL_SHEET) {
                    continue;
                }

                // An ICA payment is booked by installment, and AMS pays one each time.
                $id = $booking['document_type'] === self::ICA_PAYMENT ? Str::before($booking['document_id'], ':') : $booking['document_id'];
                $key = Str::lower("{$booking['document_type']}:{$id}");

                if ($booking['active']) {
                    $active[$key] = $booking;
                }

                if (! isset($latest[$key]) || $booking['booking_cycle'] >= $latest[$key]['booking_cycle']) {
                    $latest[$key] = $booking;
                }
            }
        }

        return ['active' => $active, 'latest' => $latest];
    }

    /**
     * @param  Collection<int, Model>  $documents  of one class
     * @return Collection<string, Collection<int, FinancieroPosting>> by document, each by booking cycle
     */
    private function postingsOf(Collection $documents): Collection
    {
        return FinancieroPosting::query()
            ->where('postable_type', $documents->first()->getMorphClass())
            ->whereIn('postable_id', $documents->map->getKey())
            ->whereIn('operation', [FinancieroPostingOperation::VOUCHER, FinancieroPostingOperation::VOUCHER_REVERSAL])
            ->orderBy('booking_cycle')
            ->orderBy('id')
            ->get(['id', 'postable_id', 'operation', 'status', 'error_code', 'booking_cycle', 'posted_at'])
            ->toBase()
            ->groupBy('postable_id');
    }

    /**
     * Whether the document counts in AMS, so that it must be booked.
     */
    public static function stands(Model $document): bool
    {
        return match (true) {
            $document instanceof ElectronicPayment => $document->status === TransactionStatus::SUCCEEDED,
            $document instanceof AgreementPayment => $document->reversed_at === null,
            $document instanceof Forgiveness, $document instanceof Exemption => ! $document->isAnnulled(),
            // What a replaced version booked stays: its correction books the difference.
            $document instanceof Declaration => in_array($document->status, [DeclarationStatus::FILED, DeclarationStatus::SUPERSEDED], true),
            $document instanceof PaymentSlip => $document->status === PaymentSlipStatus::PAID,
        };
    }

    /**
     * What its voucher is for: of a correction, the difference with the
     * version it replaces.
     */
    private static function amountOf(Model $document): ?Money
    {
        return match (true) {
            $document instanceof PaymentSlip => $document->total,
            $document instanceof Declaration => $document->loadMissing('replaces')->replaces === null
                ? $document->total_payable
                : $document->total_payable->subtract($document->replaces->total_payable),
            default => $document->getAttribute('amount'),
        };
    }

    /**
     * What Financiero calls it: its type in the registry, and its number there.
     *
     * @return array{type: string, number: string}
     */
    private function nameOf(Model $document): array
    {
        return match (true) {
            $document instanceof Exemption => ['type' => $document->kind->value, 'number' => (string) $document->consecutive],
            $document instanceof ElectronicPayment => [
                'type' => $document->payable_type === (new IcaPayment)->getMorphClass() ? self::ICA_PAYMENT : $document->getMorphClass(),
                'number' => $document->id,
            ],
            $document instanceof Declaration, $document instanceof PaymentSlip => ['type' => $document->getMorphClass(), 'number' => $document->id],
            default => ['type' => $document->getMorphClass(), 'number' => (string) $document->getAttribute('consecutive')],
        };
    }

    private function keyOf(Model $document): string
    {
        return Str::lower(implode(':', $this->nameOf($document)));
    }

    /**
     * @param  array<string, mixed>|null  $ams
     * @param  array<string, mixed>  $booking
     */
    private function found(FinancieroDifferenceKind $kind, ?array $ams, array $booking, ?string $number = null): FoundDifference
    {
        return new FoundDifference($kind, $booking['document_type'], $number ?? $booking['document_id'], $ams, $booking);
    }
}
