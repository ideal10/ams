<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Decides when postings go to the queue besides when they are recorded: the
 * ones a lost job or a dead worker left behind, the ones that waited for a
 * newer Financiero, and the ones a pause held back.
 *
 * The entity is paused when Financiero answers that it is not set up (its
 * token, its accounts): every message would fail the same way. Only the
 * message that found out is tried again meanwhile, since another one could go
 * through and hide that the problem remains.
 */
class FinancieroPostingDispatcher
{
    /** Minutes between two tries of the message that caused a pause. */
    public const PROBE_MINUTES = 5;

    /** Postings queued at once, so that a long stop does not flood the queue when it ends. */
    public const int DISPATCH_LIMIT = 200;

    public function __construct(private FinancieroPostingOrder $order) {}

    /**
     * Queues what should already have gone out, oldest first. Nothing while the
     * entity is paused, since only the message that caused it may leave
     * (`probe()`).
     *
     * @param  int  $minutes  how long a pending posting may be past its time before its job is taken for lost
     */
    public function dispatchDue(int $minutes = 10): int
    {
        $dispatched = 0;

        if (FinancieroBridgeState::current()->isPaused()) {
            return $dispatched;
        }

        foreach (FinancieroPosting::query()->stalled($minutes)->oldest()->orderBy('id')->limit(self::DISPATCH_LIMIT)->get() as $posting) {
            // Its time starts again, so that the next run does not queue it twice while its job waits its turn.
            FinancieroPosting::query()->whereKey($posting->id)->where('status', FinancieroPostingStatus::PENDING)->update(['next_attempt_at' => now()]);

            ProcessFinancieroPosting::dispatch($posting);
            $dispatched++;
        }

        return $dispatched;
    }

    /**
     * Sends again a posting that failed, waits or is stuck, without waiting
     * for its next try. Financiero is idempotent on the posting's document, so
     * this never books it twice. While the entity is paused only the message
     * that found out why may leave.
     *
     * @param  string|null  $triggeredBy  the user who asks for it
     *
     * @throws DomainException when it may not be sent again; its text is for staff
     */
    public function retry(FinancieroPosting $posting, ?string $triggeredBy = null): void
    {
        $state = FinancieroBridgeState::current();

        if ($state->isPaused() && $state->paused_by_posting_id !== $posting->id) {
            throw new DomainException("Los envíos a Financiero están detenidos: {$state->paused_message}");
        }

        DB::transaction(function () use ($posting): void {
            $posting = FinancieroPosting::query()->whereKey($posting->id)->lockForUpdate()->firstOrFail();

            if (! $posting->isRetryable()) {
                throw new DomainException('Solo se puede reintentar una contabilización fallida, en espera o detenida.');
            }

            $posting->update(['status' => FinancieroPostingStatus::PENDING, 'next_attempt_at' => null]);
        });

        ProcessFinancieroPosting::dispatch($posting->fresh(), $triggeredBy);
    }

    /**
     * Queues the postings waiting for something Financiero now reports.
     */
    public function releaseWaiting(): int
    {
        $state = FinancieroBridgeState::current();
        $released = 0;

        foreach (FinancieroPosting::query()->where('status', FinancieroPostingStatus::WAITING)->orderBy('id')->get() as $posting) {
            if (! $state->supports($posting->capability)) {
                continue;
            }

            // Guarded by the status: a withdrawal or staff may have settled it meanwhile.
            $isReleased = FinancieroPosting::query()->whereKey($posting->id)->where('status', FinancieroPostingStatus::WAITING)
                ->update(['status' => FinancieroPostingStatus::PENDING, 'capability' => null, 'next_attempt_at' => null]);

            if ($isReleased === 1) {
                ProcessFinancieroPosting::dispatch($posting);
                $released++;
            }
        }

        return $released;
    }

    /**
     * Wakes the posting that was waiting for this one. The sweep would also
     * find it, only later.
     */
    public function dispatchNext(FinancieroPosting $posting): void
    {
        $next = $this->order->next($posting);

        if ($next !== null) {
            ProcessFinancieroPosting::dispatch($next)->delay($this->order->secondsToWait($next) ?? 0);
        }
    }

    /**
     * Stops the entity's messages. Called with the posting's row locked.
     */
    public function pause(FinancieroPosting $posting, BridgeAnswer $answer): void
    {
        $state = FinancieroBridgeState::query()->lockForUpdate()->findOrFail(FinancieroBridgeState::current()->id);

        if ($state->isPaused() && $state->paused_by_posting_id !== $posting->id) {
            return;
        }

        $state->update([
            'paused_at' => $state->paused_at ?? now(),
            'paused_code' => $answer->code,
            'paused_message' => $answer->message,
            'paused_by_posting_id' => $posting->id,
            'probe_at' => now()->addMinutes(self::PROBE_MINUTES),
        ]);
    }

    /**
     * Tries again the message that caused the pause, when it is time. If it
     * can no longer be sent the pause is lifted: the next message with the
     * same problem sets it again, and no try is lost.
     *
     * @param  bool  $now  without waiting for its time, as staff ask
     */
    public function probe(bool $now = false): void
    {
        $state = FinancieroBridgeState::current();

        if (! $state->isPaused() || (! $now && $state->probe_at?->isFuture())) {
            return;
        }

        $posting = FinancieroPosting::query()->find($state->paused_by_posting_id);

        if ($posting === null || ! in_array($posting->status, [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::PROCESSING], true)) {
            $this->resume();

            return;
        }

        $state->update(['probe_at' => now()->addMinutes(self::PROBE_MINUTES)]);
        ProcessFinancieroPosting::dispatch($posting);
    }

    /**
     * Lifts the pause if the posting is the one that caused it: it got
     * through, or it will never be sent.
     */
    public function resumeAfter(FinancieroPosting $posting): void
    {
        if (FinancieroBridgeState::current()->paused_by_posting_id === $posting->id) {
            $this->resume();
        }
    }

    private function resume(): void
    {
        DB::transaction(fn () => FinancieroBridgeState::query()->lockForUpdate()->findOrFail(FinancieroBridgeState::current()->id)->update([
            'paused_at' => null,
            'paused_code' => null,
            'paused_message' => null,
            'paused_by_posting_id' => null,
            'probe_at' => null,
        ]));

        $this->dispatchDue(minutes: 0);
    }
}
