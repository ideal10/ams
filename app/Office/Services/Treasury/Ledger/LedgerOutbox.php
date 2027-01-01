<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Support\LocalDate;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

/**
 * Keeps ledger failures away from payments. The flows that move money call
 * `record()` inside their own database transaction, which only saves an event;
 * the ledger is written from it once that transaction commits. A failure is
 * logged and kept on the event, never thrown: the money was received whether or
 * not the ledger could record it. `treasury:repair-ledger` tries again what
 * failed and what a process that died left behind.
 *
 * Events of one stream are recorded in order and stop at the first failure,
 * because a later one depends on it (an abono is split over what the earlier
 * ones left owed).
 */
class LedgerOutbox
{
    /** Seconds the ledger waits for a row lock; the caller is often a webhook. */
    private const LOCK_WAIT_SECONDS = 5;

    public function __construct(
        private DocumentLedger $documents,
        private AgreementLedger $agreements,
    ) {}

    /**
     * Saves what the ledger must record, and records it after the current
     * transaction commits. Records nothing while the tenant has the ledger
     * off (`TenantFeature::TreasuryLedger`).
     *
     * @param  CarbonInterface|null  $occurredOn  the calendar day it happened, where the entity is (an instant goes through LocalDate::at()); today when null
     * @param  FinancieroPosting|null  $posting  linked to the ledger transaction once it exists
     * @param  list<array{fiscal_year: int, concept: string, amount: int|float|string}>|null  $allocation
     */
    public function record(
        LedgerEventKind $kind,
        Model $source,
        ?CarbonInterface $occurredOn = null,
        ?string $createdBy = null,
        ?FinancieroPosting $posting = null,
        ?array $allocation = null,
    ): ?LedgerEvent {
        if (! TenantFeature::TreasuryLedger->active()) {
            return null;
        }

        $event = LedgerEvent::query()->create([
            'stream' => self::stream($source),
            'kind' => $kind,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'posting_id' => $posting?->id,
            'occurred_on' => ($occurredOn ?? LocalDate::at())->toDateString(),
            'created_by' => $createdBy ?? auth('office')->id(),
            'allocation' => $allocation,
        ]);

        DB::afterCommit(fn () => $this->process($event->stream));

        return $event;
    }

    /**
     * The events that must be recorded in order with the source's.
     */
    public static function stream(Model $source): string
    {
        return $source instanceof AgreementPayment
            ? (new Agreement)->getMorphClass().':'.$source->agreement_id
            : $source->getMorphClass().':'.$source->getKey();
    }

    /**
     * Records the stream's pending events. Never throws.
     *
     * @return bool whether nothing is left to record
     */
    public function process(string $stream): bool
    {
        try {
            DB::statement('SET SESSION innodb_lock_wait_timeout = '.self::LOCK_WAIT_SECONDS);

            foreach (LedgerEvent::query()->unrecorded()->where('stream', $stream)->orderBy('id')->pluck('id') as $id) {
                if (! $this->processEvent($id)) {
                    return false;
                }
            }

            return true;
        } catch (Throwable $e) {
            Log::error('The treasury ledger could not process its events: '.$e->getMessage(), ['stream' => $stream, 'exception' => $e]);

            return false;
        } finally {
            rescue(fn () => DB::statement('SET SESSION innodb_lock_wait_timeout = @@GLOBAL.innodb_lock_wait_timeout'));
        }
    }

    private function processEvent(int $id): bool
    {
        try {
            DB::transaction(function () use ($id): void {
                // By primary key only: a range lock here could make a payment wait to save its own event.
                $event = LedgerEvent::query()->whereKey($id)->lockForUpdate()->first();

                if ($event === null || $event->recorded_at !== null) {
                    return;
                }

                $transaction = $this->write($event);

                if ($transaction !== null && $event->posting_id !== null) {
                    // Without touching `updated_at`, which tells how long the posting has been waiting.
                    FinancieroPosting::query()->whereKey($event->posting_id)->toBase()->update(['transaction_id' => $transaction->id]);
                }

                $event->update(['recorded_at' => now(), 'attempts' => $event->attempts + 1, 'last_error' => null]);
            }, attempts: 3);

            return true;
        } catch (Throwable $e) {
            Log::error('The treasury ledger could not record an event: '.$e->getMessage(), ['ledger_event_id' => $id, 'exception' => $e]);

            LedgerEvent::query()->whereKey($id)->whereNull('recorded_at')->increment('attempts', 1, ['last_error' => $e->getMessage()]);

            return false;
        }
    }

    private function write(LedgerEvent $event): ?Transaction
    {
        $source = $event->loadSource() ?? throw new LogicException("The source [{$event->source_type} {$event->source_id}] no longer exists.");

        return match ($event->kind) {
            LedgerEventKind::CHARGE => $this->agreements->charge($source),
            LedgerEventKind::CHARGE_REVERSAL => $this->agreements->annul($source, $event->occurred_on, $event->created_by),
            LedgerEventKind::PAYMENT => $source instanceof AgreementPayment
                ? $this->agreements->recordPayment($source)
                : $this->documents->recordPayment($source, $this->payable($source), $source->amount, $event->occurred_on, $event->created_by, $event->allocation),
            LedgerEventKind::PAYMENT_REVERSAL => $source instanceof AgreementPayment
                ? $this->agreements->reversePayment($source, $event->occurred_on, $event->created_by)
                : $this->documents->reversePayment($source, $event->occurred_on, $event->created_by),
            LedgerEventKind::SETTLEMENT => $this->documents->recordSettlement($source, $event->occurred_on),
            LedgerEventKind::SETTLEMENT_REVERSAL => $this->documents->reverseSettlement($source, $event->occurred_on, $event->created_by),
        };
    }

    /**
     * What the payment settled, even if it was annulled (soft-deleted) since.
     */
    private function payable(ElectronicPayment|PaymentReceipt $source): Model
    {
        return (new (Model::getActualClassNameForMorph($source->payable_type)))->newQueryWithoutScopes()->find($source->payable_id)
            ?? throw new LogicException("The payable [{$source->payable_type} {$source->payable_id}] no longer exists.");
    }
}
