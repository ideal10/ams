<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPostingAttempt;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\BridgeHealth;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Services\Treasury\Financiero\FinancieroPostingDispatcher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingHandlers;
use App\Office\Services\Treasury\Financiero\FinancieroPostingOrder;
use App\Office\Services\Treasury\Financiero\Handlers\FinancieroPostingHandler;
use App\Office\Services\Treasury\Financiero\Handlers\InvoiceSyncHandler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one posting to Financiero.
 *
 * Runs on the queue, after the payment's transaction has committed, so a slow
 * or unavailable Financiero never delays recording the payment. The posting is
 * claimed under a row lock, so two jobs cannot both send it. One document's
 * postings go out in order (`FinancieroPostingOrder`).
 *
 * The row drives the retries, not the queue: the job never throws for what
 * Financiero answers, it writes on the posting what came of it and when it is
 * tried again, and queues itself for then. A job that is lost is replaced by
 * the sweep (`FinancieroPostingDispatcher`).
 */
class ProcessFinancieroPosting implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Seconds before each new try after a temporary problem; the last one repeats, without limit. */
    public const BACKOFF = [30, 120, 600, 1800, 3600];

    /** Its own queue and worker: long exports on the default one must not hold bookings back. */
    public const string QUEUE = 'financiero';

    public int $tries = 1;

    /** An invoice's copy takes two calls on a Financiero from before the contract. */
    public int $timeout = 90;

    /**
     * @param  string|null  $triggeredBy  the user who asked for a retry
     */
    public function __construct(public FinancieroPosting $posting, public ?string $triggeredBy = null)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(
        FinancieroPostingHandlers $handlers,
        FinancieroPostingOrder $order,
        FinancieroPostingDispatcher $dispatcher,
        FinancieroApiClient $client,
        BridgeHealth $health,
    ): void {
        $health->ensureKnown();
        [$posting, $attempt] = $this->claim($order, $dispatcher);

        if ($posting === null) {
            return;
        }

        $handler = null;

        try {
            $handler = $handlers->for($posting);
            $message = $handler->message($posting, $attempt->trigger);

            if ($message === null) {
                $this->skip($posting, $attempt, $dispatcher);

                return;
            }

            $this->prepare($posting, $attempt, $message);
            $answer = $client->send($message, $posting);
        } catch (BridgeException $e) {
            $answer = $e->answer;
        } catch (Throwable $e) {
            report($e);
            $answer = BridgeAnswer::refused('temporary.internal', 'Error inesperado de AMS al preparar el envío a Financiero.');
        }

        if ($handler instanceof InvoiceSyncHandler) {
            $handler->catchUp($posting, $answer);
        }

        if (! $this->apply($posting, $attempt, $answer, $order, $dispatcher)) {
            return;
        }

        if ($handler !== null) {
            $this->mirrorOutcome($handler, $posting, $answer);
        }

        // An answer that sets no pause ends the one this posting caused. Silence, or an error on this side, says nothing.
        if (! $answer->isConfig() && ! ($answer->isTemporary() && $answer->status === null)) {
            $dispatcher->resumeAfter($posting);
        }

        if ($answer->contractInDoubt) {
            $health->refresh();
            $dispatcher->releaseWaiting();
        }

        if (in_array($posting->status, [FinancieroPostingStatus::POSTED, FinancieroPostingStatus::SKIPPED], true)) {
            $dispatcher->dispatchNext($posting);
        } elseif ($posting->status === FinancieroPostingStatus::PENDING && $posting->next_attempt_at !== null) {
            $this->comeBackIn((int) ceil(now()->diffInSeconds($posting->next_attempt_at, false)));
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error('A Financiero posting job died; the sweep sends the posting again: '.$e?->getMessage(), $this->context($this->posting));
    }

    /**
     * Marks the posting as being sent and opens its attempt, unless it is
     * already sent, being sent by another worker, not for AMS to send, held
     * back by a pause, beyond what this Financiero can take, or not yet due.
     * One that only has to wait some time is queued again for then; one that
     * waits for another posting is dispatched when that one is done.
     *
     * @return array{FinancieroPosting|null, FinancieroPostingAttempt|null}
     */
    private function claim(FinancieroPostingOrder $order, FinancieroPostingDispatcher $dispatcher): array
    {
        $wait = 0;
        $superseded = null;

        $claimed = DB::transaction(function () use ($order, &$wait, &$superseded): array {
            $posting = FinancieroPosting::query()->whereKey($this->posting->getKey())->lockForUpdate()->first();

            if ($posting === null || ! $posting->isSendable()) {
                // The worker sending it may have died: come back once that is certain.
                $wait = $posting?->status === FinancieroPostingStatus::PROCESSING ? $posting->secondsUntilStale() : 0;

                return [null, null];
            }

            if ($order->isSuperseded($posting)) {
                $posting->update(['status' => FinancieroPostingStatus::SKIPPED]);
                $superseded = $posting;

                return [null, null];
            }

            $state = FinancieroBridgeState::current();
            $isProbe = $state->isPaused() && $state->paused_by_posting_id === $posting->id;

            if ($state->isPaused() && ! $isProbe) {
                return [null, null];
            }

            $message = Contract::message($posting->type);
            $capability = $message === null ? null : $message::capability($posting->booking_cycle, $posting->may_be_booked);

            if (! $state->supports($capability)) {
                $posting->update(['status' => FinancieroPostingStatus::WAITING, 'capability' => $capability]);

                return [null, null];
            }

            $wait = $isProbe || $posting->next_attempt_at === null ? 0 : (int) max(0, ceil(now()->diffInSeconds($posting->next_attempt_at, false)));
            $wait = $wait > 0 ? $wait : $order->secondsToWait($posting);

            if ($wait !== 0) {
                return [null, null];
            }

            $posting->update([
                'status' => FinancieroPostingStatus::PROCESSING,
                'attempts' => $posting->attempts + 1,
                'last_attempted_at' => now(),
                'next_attempt_at' => null,
                'capability' => null,
                'correlation_id' => $posting->correlation_id ?? (string) Str::ulid(),
            ]);

            return [$posting, $posting->attemptLog()->create(['started_at' => now(), 'triggered_by' => $this->triggeredBy])];
        });

        if ($superseded !== null) {
            $dispatcher->resumeAfter($superseded);
            $dispatcher->dispatchNext($superseded);
        } elseif ($wait > 0) {
            $this->comeBackIn($wait);
        }

        return $claimed;
    }

    /**
     * Fixes what is sent, before sending it. A posting an earlier try may have
     * booked goes out with that same content, so Financiero recognises it;
     * one that nobody can compare, or that was never booked, is built again.
     */
    private function prepare(FinancieroPosting $posting, FinancieroPostingAttempt $attempt, BridgeMessage $message): void
    {
        $body = $message->body();

        if ($posting->may_be_booked && $posting->payload !== null && FinancieroBridgeState::current()->supports(Contract::SPOKEN)) {
            // Only who asks for it may change; it is not part of the content.
            $user = array_intersect_key($body, ['user_document' => true]);
            $body = [...array_diff_key($posting->payload, ['user_document' => true]), ...$user];
        }

        $posting->update(['payload' => $body, 'content_hash' => Contract::hash($body), 'may_be_booked' => true]);
        $attempt->update(['payload' => $body]);
    }

    /**
     * There is nothing left to book.
     */
    private function skip(FinancieroPosting $posting, FinancieroPostingAttempt $attempt, FinancieroPostingDispatcher $dispatcher): void
    {
        $attempt->update(['finished_at' => now(), 'outcome' => 'skipped']);
        $posting->update(['status' => FinancieroPostingStatus::SKIPPED, 'error_code' => null, 'last_error' => null]);

        $dispatcher->resumeAfter($posting);
        $dispatcher->dispatchNext($posting);
    }

    /**
     * Writes on the posting what came of the attempt, under its lock. Nothing
     * but the attempt when this worker was taken for dead and the posting is no
     * longer its own: whoever took over says what came of it.
     */
    private function apply(FinancieroPosting $posting, FinancieroPostingAttempt $attempt, BridgeAnswer $answer, FinancieroPostingOrder $order, FinancieroPostingDispatcher $dispatcher): bool
    {
        return DB::transaction(function () use ($posting, $attempt, $answer, $order, $dispatcher): bool {
            $current = FinancieroPosting::query()->whereKey($posting->getKey())->lockForUpdate()->first();

            $attempt->update([
                'finished_at' => now(),
                'outcome' => $answer->isDone() ? 'posted' : 'failed',
                'error_code' => $answer->code,
                'http_status' => $answer->status,
                'error' => $answer->isDone() ? null : $answer->message,
                'response' => $answer->body,
            ]);

            if ($current?->status !== FinancieroPostingStatus::PROCESSING || $current->attempts !== $posting->attempts) {
                return false;
            }

            if ($answer->isDone()) {
                $posting->update([
                    'status' => FinancieroPostingStatus::POSTED,
                    'posted_at' => now(),
                    'financiero_reference' => $answer->body,
                    'first_failed_at' => null,
                    'error_code' => null,
                    'last_error' => null,
                ]);
                FinancieroBridgeState::current()->update(['last_success_at' => now()]);
                FinancieroDifference::repairedBy($posting);

                return true;
            }

            $posting->fill([
                'may_be_booked' => $posting->may_be_booked && ! $answer->nothingBooked,
                'first_failed_at' => $posting->first_failed_at ?? now(),
                'error_code' => $answer->code,
                'last_error' => $answer->message,
            ]);

            match (true) {
                // Its document was withdrawn meanwhile: the reversal takes it from here.
                $order->isSuperseded($posting) => $posting->fill(['status' => FinancieroPostingStatus::SKIPPED]),
                $answer->waitsFor !== null => $posting->fill(['status' => FinancieroPostingStatus::WAITING, 'capability' => $answer->waitsFor]),
                // Not this posting's fault, so it does not count as one of its tries.
                $answer->isConfig() => $posting->fill(['status' => FinancieroPostingStatus::PENDING, 'attempts' => $posting->attempts - 1]),
                $answer->isTemporary() => $posting->fill([
                    'status' => FinancieroPostingStatus::PENDING,
                    'next_attempt_at' => now()->addSeconds($answer->retryAfter ?? self::BACKOFF[min($posting->attempts, count(self::BACKOFF)) - 1]),
                ]),
                default => $posting->fill(['status' => FinancieroPostingStatus::FAILED]),
            };

            $posting->save();

            if ($answer->isConfig() && $posting->status === FinancieroPostingStatus::PENDING) {
                $dispatcher->pause($posting, $answer);
            }

            return true;
        });
    }

    /**
     * The document's own columns only mirror the posting, so failing to write
     * them must neither hide what Financiero answered nor send it again.
     */
    private function mirrorOutcome(FinancieroPostingHandler $handler, FinancieroPosting $posting, BridgeAnswer $answer): void
    {
        try {
            $handler->recordOutcome($posting, $answer);
        } catch (Throwable $e) {
            Log::error('A Financiero posting outcome could not be mirrored on its document: '.$e->getMessage(), [...$this->context($posting), 'exception' => $e]);
        }
    }

    /**
     * Queues the posting again, as a new job. A synchronous queue would run it
     * right away, so there the sweep or staff send it.
     */
    private function comeBackIn(int $seconds): void
    {
        if (! $this->job instanceof SyncJob) {
            self::dispatch($this->posting, $this->triggeredBy)->delay(max(0, $seconds));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function context(FinancieroPosting $posting): array
    {
        return [
            'financiero_posting_id' => $posting->id,
            'idempotency_key' => $posting->idempotency_key,
            'correlation_id' => $posting->correlation_id,
        ];
    }
}
