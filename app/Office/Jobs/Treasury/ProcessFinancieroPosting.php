<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Treasury\Financiero\FinancieroPostingHandlers;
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
 * failed one from the postings screen.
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

    public function handle(FinancieroPostingHandlers $handlers): void
    {
        $posting = $this->claim();

        if ($posting === null) {
            return;
        }

        $attempt = $posting->attemptLog()->create(['started_at' => now(), 'triggered_by' => $this->triggeredBy]);
        $handler = $handlers->for($posting);

        try {
            $response = $handler->send($posting);
        } catch (Throwable $e) {
            $attempt->update(['finished_at' => now(), 'outcome' => 'failed', 'error' => $e->getMessage()]);
            $posting->update(['status' => FinancieroPostingStatus::FAILED, 'last_error' => $e->getMessage()]);
            $handler->recordOutcome($posting, null, $e);

            // A synchronous queue has no retry; surfacing the error there would only fail the caller.
            if ($this->job instanceof SyncJob) {
                Log::error('Financiero posting failed: '.$e->getMessage(), $this->context($posting));

                return;
            }

            throw $e;
        }

        if ($response === null) {
            $attempt->update(['finished_at' => now(), 'outcome' => 'skipped']);
            $posting->update(['status' => FinancieroPostingStatus::SKIPPED, 'last_error' => null]);

            return;
        }

        $attempt->update(['finished_at' => now(), 'outcome' => 'posted', 'response' => $response]);
        $posting->update([
            'status' => FinancieroPostingStatus::POSTED,
            'posted_at' => now(),
            'financiero_reference' => $response,
            'last_error' => null,
        ]);
        $handler->recordOutcome($posting, $response, null);
    }

    public function failed(Throwable $e): void
    {
        Log::error('Financiero posting gave up after '.$this->tries.' attempts: '.$e->getMessage(), $this->context($this->posting));
    }

    /**
     * Marks the posting as being sent, unless it is already sent, being sent
     * by another worker, or not for AMS to send.
     */
    private function claim(): ?FinancieroPosting
    {
        return DB::transaction(function (): ?FinancieroPosting {
            $posting = FinancieroPosting::query()->whereKey($this->posting->getKey())->lockForUpdate()->first();

            if ($posting === null || ! $posting->isSendable()) {
                return null;
            }

            $posting->update([
                'status' => FinancieroPostingStatus::PROCESSING,
                'attempts' => $posting->attempts + 1,
                'last_attempted_at' => now(),
            ]);

            return $posting;
        });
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
