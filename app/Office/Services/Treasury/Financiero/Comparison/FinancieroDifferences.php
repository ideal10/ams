<?php

namespace App\Office\Services\Treasury\Financiero\Comparison;

use App\Office\Enums\Treasury\FinancieroDifferenceKind;
use App\Office\Enums\Treasury\FinancieroDifferenceStatus;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Treasury\Financiero\FinancieroDryRun;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the differences the comparison finds, and repairs them: the copy of an
 * invoice by itself, and what changes the books only when staff approve it.
 */
class FinancieroDifferences
{
    /** Days during which a copy that is wrong again after being sent is left to staff. */
    private const int REPAIR_ONCE_DAYS = 7;

    public function __construct(private FinancieroPostingRecorder $postings, private FinancieroDryRun $dryRun) {}

    /**
     * Writes a difference, or that it is still there. One that was dismissed
     * is open again only if it changed, and one whose repair ended and changed
     * nothing is left to staff.
     */
    public function record(FoundDifference $found, CarbonInterface $seenAt): FinancieroDifference
    {
        $difference = $this->of($found)->whereIn('status', FinancieroDifferenceStatus::FOLLOWED)->latest('id')->first()
            ?? new FinancieroDifference([
                'kind' => $found->kind,
                'document_type' => $found->documentType,
                'document_number' => $found->documentNumber,
                'status' => FinancieroDifferenceStatus::OPEN,
                'first_seen_at' => $seenAt,
            ]);

        $hasChanged = $difference->exists && ($difference->ams != $found->ams || $difference->financiero != $found->financiero);

        if ($hasChanged && $difference->status === FinancieroDifferenceStatus::DISMISSED) {
            $difference->fill(['status' => FinancieroDifferenceStatus::OPEN, 'resolved_by' => null]);
        }

        $wasRepairedInVain = $difference->status === FinancieroDifferenceStatus::APPROVED && $difference->posting?->status->isDone() !== false;

        if ($wasRepairedInVain) {
            $difference->fill(['status' => FinancieroDifferenceStatus::OPEN, 'resolved_by' => null]);
        }

        $difference->fill(['ams' => $found->ams, 'financiero' => $found->financiero, 'last_seen_at' => $seenAt])->save();

        if ($found->repairsItself && ! $wasRepairedInVain && $difference->status === FinancieroDifferenceStatus::OPEN && ! $this->wasJustRepaired($found)) {
            $this->repairCopy($difference);
        }

        return $difference;
    }

    /**
     * What a whole comparison did not find again is gone, unless it left the
     * document for later or its repair is still on its way.
     *
     * @param  list<FinancieroDifferenceKind>  $kinds  the ones it looked for
     * @param  list<array{string, string}>  $left  the documents it did not judge, by type and number
     */
    public function closeGone(array $kinds, array $left, CarbonInterface $seenAt): void
    {
        $left = array_fill_keys(array_map(fn (array $document): string => implode(':', $document), $left), true);

        FinancieroDifference::query()
            ->with('posting')
            ->whereIn('kind', $kinds)
            ->whereIn('status', FinancieroDifferenceStatus::FOLLOWED)
            ->where('last_seen_at', '<', $seenAt)
            ->lazyById()
            ->each(function (FinancieroDifference $difference) use ($left): void {
                $isOnItsWay = $difference->status === FinancieroDifferenceStatus::APPROVED && $difference->posting?->status->isDone() === false;

                if (! $isOnItsWay && ! isset($left["{$difference->document_type}:{$difference->document_number}"])) {
                    $difference->update(['status' => FinancieroDifferenceStatus::GONE]);
                }
            });
    }

    /**
     * Repairs a difference as staff ask. What it books is asked of Financiero
     * first, so that one in a closed period is refused now and not later.
     *
     * @throws DomainException when it cannot be repaired from AMS, or would be refused; its text is for staff
     */
    public function approve(FinancieroDifference $difference, OfficeUser $user): FinancieroDifference
    {
        if (! $difference->kind->isRepairable()) {
            throw new DomainException('Esta diferencia no se corrige desde AMS: corríjala en el sistema que tiene el dato equivocado.');
        }

        if ($difference->kind->isOfCopy()) {
            return DB::transaction(fn (): FinancieroDifference => $this->repairCopy($this->lockOpen($difference), $user));
        }

        $document = $this->documentOf($difference) ?? throw new DomainException('AMS no tiene este documento: anule el comprobante en Financiero.');
        $isStillBooked = $difference->kind === FinancieroDifferenceKind::BOOKING_ACTIVE_AFTER_REVERSAL;
        $cycle = (int) ($difference->financiero['booking_cycle'] ?? 0);
        $reversedCycle = $difference->kind === FinancieroDifferenceKind::BOOKING_REVERSED_ONLY_THERE ? $cycle : null;
        $reason = "Corrección aprobada: {$difference->kind->label()}.";

        if (! $isStillBooked) {
            $this->assertWouldBeBooked($document, $reversedCycle, $user);
        }

        return DB::transaction(function () use ($difference, $user, $document, $isStillBooked, $cycle, $reversedCycle, $reason): FinancieroDifference {
            $difference = $this->lockOpen($difference);
            // Annulled or restored since it was compared, its booking is another matter. The lock keeps it so until this ends.
            $document = $document->newQuery()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();

            $posting = match (true) {
                BookingComparison::stands($document) === $isStillBooked => null,
                $isStillBooked => $this->postings->reverseAgain($document, $cycle, $reason, $user),
                default => $this->postings->rebook($document, $reversedCycle, $reason, $user),
            } ?? throw new DomainException('El registro cambió desde la última comparación: espere a la siguiente.');

            return $this->approved($difference, $posting, $user);
        });
    }

    /**
     * Staff saw it and there is nothing to repair.
     *
     * @throws DomainException when it is no longer open
     */
    public function dismiss(FinancieroDifference $difference, OfficeUser $user, string $note): FinancieroDifference
    {
        return DB::transaction(function () use ($difference, $user, $note): FinancieroDifference {
            $difference = $this->lockOpen($difference);
            $difference->update(['status' => FinancieroDifferenceStatus::DISMISSED, 'resolved_by' => $user->id, 'note' => $note]);

            return $difference;
        });
    }

    private function repairCopy(FinancieroDifference $difference, ?OfficeUser $user = null): FinancieroDifference
    {
        return $this->approved($difference, $this->postings->syncNumber((int) $difference->document_number), $user);
    }

    private function approved(FinancieroDifference $difference, FinancieroPosting $posting, ?OfficeUser $user): FinancieroDifference
    {
        // A synchronous queue has sent it by now.
        $isRepaired = $posting->fresh()?->status === FinancieroPostingStatus::POSTED;
        $difference->update([
            'status' => $isRepaired ? FinancieroDifferenceStatus::REPAIRED : FinancieroDifferenceStatus::APPROVED,
            'posting_id' => $posting->id,
            'resolved_by' => $user?->id,
        ]);

        return $difference;
    }

    /**
     * @throws DomainException
     */
    private function lockOpen(FinancieroDifference $difference): FinancieroDifference
    {
        $current = FinancieroDifference::query()->whereKey($difference->id)->lockForUpdate()->firstOrFail();

        return $current->status === FinancieroDifferenceStatus::OPEN ? $current : throw new DomainException('Esta diferencia ya no está abierta.');
    }

    /**
     * @throws DomainException
     */
    private function assertWouldBeBooked(Model $document, ?int $reversedCycle, OfficeUser $user): void
    {
        $voucher = $this->postings->latest($document, FinancieroPostingOperation::VOUCHER);

        if ($voucher === null) {
            return;
        }

        $next = $voucher->replicate(['payload', 'content_hash', 'idempotency_key'])->fill([
            'booking_cycle' => $reversedCycle === null ? $voucher->booking_cycle : max($voucher->booking_cycle, $reversedCycle) + 1,
            'may_be_booked' => false,
        ]);
        $refusal = $this->dryRun->refusal($next, $user);

        if ($refusal !== null) {
            throw new DomainException("Financiero no la contabilizaría: {$refusal->message}");
        }
    }

    /**
     * Whether the same copy was sent for the same reason a few days ago, and
     * that did not last.
     */
    private function wasJustRepaired(FoundDifference $found): bool
    {
        return $this->of($found)
            ->where('status', FinancieroDifferenceStatus::REPAIRED)
            ->where('last_seen_at', '>', now()->subDays(self::REPAIR_ONCE_DAYS))
            ->exists();
    }

    /**
     * @return Builder<FinancieroDifference>
     */
    private function of(FoundDifference $found): Builder
    {
        return FinancieroDifference::query()
            ->where('kind', $found->kind)
            ->where('document_type', $found->documentType)
            ->where('document_number', $found->documentNumber);
    }

    private function documentOf(FinancieroDifference $difference): ?Model
    {
        $number = $difference->document_number;

        return match ($difference->document_type) {
            'electronic_payment', 'ica_electronic_payment' => ElectronicPayment::query()->find(explode(':', $number)[0]),
            'agreement_payment' => AgreementPayment::query()->where('consecutive', $number)->first(),
            'forgiveness' => Forgiveness::query()->where('consecutive', $number)->first(),
            'exoneration', 'exemption' => Exemption::query()->where('kind', $difference->document_type)->where('consecutive', $number)->first(),
            'ica_tax_declaration' => Declaration::query()->find($number),
            'ica_tax_payment_slip' => PaymentSlip::query()->find($number),
            default => null,
        };
    }
}
