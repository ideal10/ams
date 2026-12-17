<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPostingAttempt;
use App\Office\Services\Treasury\Financiero\FinancieroPostingHandlers;
use App\Office\Services\Treasury\Financiero\FinancieroPostingOrder;
use App\Office\Services\Treasury\Financiero\Handlers\FinancieroPostingHandler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one Financiero posting (a voucher or its reversal).
 *
 * Runs on the queue, after the payment's transaction has committed, so a slow
 * or unavailable Financiero never delays recording the payment. The posting is
 * claimed under a row lock, so a retry and a queued attempt cannot both send
 * it; Financiero is idempotent on the same keys besides. Every try is kept as
 * an attempt, and the posting's status says where it stands: staff retry a
 * failed one from the postings screen. One document's postings go out in order
 * (`FinancieroPostingOrder`).
 */
class ProcessFinancieroPosting implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /**
     * @param  string|null  $triggeredBy  the user who asked for a retry
     */
    public function __construct(public FinancieroPosting $posting, public ?string $triggeredBy = null) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(FinancieroPostingHandlers $handlers, FinancieroPostingOrder $order): void
    {
        [$posting, $attempt] = $this->claim($order);

        if ($posting === null) {
            return;
        }

        try {
            $handler = $handlers->for($posting);
            $response = $handler->send($posting, $attempt->trigger);
        } catch (Throwable $e) {
            $this->fails($posting, $attempt, $handler ?? null, $e, $order);

            return;
        }

        $posted = $response !== null;
        $attempt->update(['finished_at' => now(), 'outcome' => $posted ? 'posted' : 'skipped', 'response' => $response]);
        $posting->update($posted
            ? ['status' => FinancieroPostingStatus::POSTED, 'posted_at' => now(), 'financiero_reference' => $response, 'last_error' => null]
            : ['status' => FinancieroPostingStatus::SKIPPED, 'last_error' => null]);

        if ($posted) {
            $this->mirrorOutcome($handler, $posting, $response, null);
        }

        $this->dispatchNext($posting, $order);
    }

    /**
     * Keeps the failure and, unless the posting no longer has to go out, hands
     * it to the queue for another try.
     */
    private function fails(FinancieroPosting $posting, FinancieroPostingAttempt $attempt, ?FinancieroPostingHandler $handler, Throwable $e, FinancieroPostingOrder $order): void
    {
        $attempt->update(['finished_at' => now(), 'outcome' => 'failed', 'error' => $e->getMessage()]);

        $superseded = DB::transaction(function () use ($posting, $e, $order): bool {
            FinancieroPosting::query()->whereKey($posting->getKey())->lockForUpdate()->first();
            $superseded = $order->isSuperseded($posting);
            $posting->update([
                'status' => $superseded ? FinancieroPostingStatus::SKIPPED : FinancieroPostingStatus::FAILED,
                'last_error' => $e->getMessage(),
            ]);

            return $superseded;
        });

        if ($handler !== null) {
            $this->mirrorOutcome($handler, $posting, null, $e);
        }

        if ($superseded) {
            $this->dispatchNext($posting, $order);

            return;
        }

        // A synchronous queue has no retry; surfacing the error there would only fail the caller.
        if ($this->job instanceof SyncJob) {
            Log::error('Financiero posting failed: '.$e->getMessage(), $this->context($posting));

            return;
        }

        throw $e;
    }

    /**
     * The document's own columns only mirror the posting, so failing to write
     * them must neither hide what Financiero answered nor send it again.
     *
     * @param  array<string, mixed>|null  $response
     */
    private function mirrorOutcome(FinancieroPostingHandler $handler, FinancieroPosting $posting, ?array $response, ?Throwable $error): void
    {
        try {
            $handler->recordOutcome($posting, $response, $error);
        } catch (Throwable $e) {
            Log::error('A Financiero posting outcome could not be mirrored on its document: '.$e->getMessage(), [...$this->context($posting), 'exception' => $e]);
        }
    }

    /**
     * Wakes the posting that was waiting for this one. The sweep would also
     * find it, only later.
     */
    private function dispatchNext(FinancieroPosting $posting, FinancieroPostingOrder $order): void
    {
        $next = $order->next($posting);

        if ($next !== null) {
            self::dispatch($next)->delay($order->secondsToWait($next) ?? 0);
        }
    }

    public function failed(Throwable $e): void
    {
        Log::error('Financiero posting gave up after '.$this->tries.' attempts: '.$e->getMessage(), $this->context($this->posting));
    }

    /**
     * Marks the posting as being sent and opens its attempt, unless it is
     * already sent, being sent by another worker, not for AMS to send, or
     * waiting for its turn (`FinancieroPostingOrder`). A posting that only has
     * to wait some time is released back to the queue until then; one that
     * waits for another posting is dispatched again when that one is done.
     *
     * @return array{FinancieroPosting|null, FinancieroPostingAttempt|null}
     */
    private function claim(FinancieroPostingOrder $order): array
    {
        $wait = 0;
        $superseded = null;

        $claimed = DB::transaction(function () use ($order, &$wait, &$superseded): array {
            $posting = FinancieroPosting::query()->whereKey($this->posting->getKey())->lockForUpdate()->first();

            if ($posting === null || ! $posting->isSendable()) {
                // This may be the queue's own retry of a worker that died: come back once that is certain.
                $wait = $posting?->status === FinancieroPostingStatus::PROCESSING ? $posting->secondsUntilStale() : 0;

                return [null, null];
            }

            if ($order->isSuperseded($posting)) {
                $posting->update(['status' => FinancieroPostingStatus::SKIPPED]);
                $superseded = $posting;

                return [null, null];
            }

            $wait = $order->secondsToWait($posting);

            if ($wait !== 0) {
                return [null, null];
            }

            $posting->update([
                'status' => FinancieroPostingStatus::PROCESSING,
                'attempts' => $posting->attempts + 1,
                'last_attempted_at' => now(),
            ]);

            return [$posting, $posting->attemptLog()->create(['started_at' => now(), 'triggered_by' => $this->triggeredBy])];
        });

        if ($superseded !== null) {
            $this->dispatchNext($superseded, $order);
        } elseif ($wait > 0 && ! $this->job instanceof SyncJob) {
            $this->release($wait);
        }

        return $claimed;
    }

    /**
     * @return array<string, mixed>
     */
    private function context(FinancieroPosting $posting): array
    {
        return [
            'financiero_posting_id' => $posting->id,
            'idempotency_key' => $posting->idempotency_key,
        ];
    }
}
