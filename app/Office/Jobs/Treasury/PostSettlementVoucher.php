<?php

namespace App\Office\Jobs\Treasury;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Services\Financiero\Treasury\FinancieroExemptionVoucher;
use App\Office\Services\Financiero\Treasury\FinancieroForgivenessVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Posts a forgiveness's or an exemption's accounting voucher (or its reversal) to
 * Financiero.
 *
 * Runs on the queue, after the document's transaction has committed, so a slow
 * or unavailable Financiero never blocks settling the debt. Financiero treats both
 * calls as idempotent on the document consecutive, so retries are safe. The
 * outcome of every attempt is stored on the document (`financiero_*` columns).
 *
 * Used while the tenant has the posting log off (`TenantFeature::FinancieroPostingLog`).
 * Once it is on, a job still in the queue hands its booking to the posting log
 * instead. Remove when every tenant has the posting log on and no such job can
 * be left in a queue.
 */
class PostSettlementVoucher implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public Forgiveness|Exemption $document, public bool $reversal = false) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(FinancieroPostingRecorder $postings, FinancieroApiClient $client): void
    {
        if (TenantFeature::FinancieroPostingLog->active()) {
            $postings->queueFromLegacyJob($this->document, $this->reversal ? FinancieroPostingOperation::VOUCHER_REVERSAL : FinancieroPostingOperation::VOUCHER);

            return;
        }

        $document = $this->document->newQueryWithoutScopes()->find($this->document->getKey());

        // A document annulled before its voucher went out has nothing to post; the reversal job covers any partial post.
        if ($document === null || (! $this->reversal && $document->isAnnulled())) {
            return;
        }

        $voucher = $document instanceof Forgiveness
            ? app(FinancieroForgivenessVoucher::class)
            : app(FinancieroExemptionVoucher::class);

        try {
            $answer = $client->send($this->reversal ? $voucher->reversal($document) : $voucher->voucher($document));

            if (! $answer->isDone()) {
                throw new BridgeException($answer);
            }
        } catch (Throwable $e) {
            $document->forceFill(['financiero_sync_error' => $e->getMessage()])->saveQuietly();

            // A synchronous queue has no retry; surfacing the error there would only fail the caller.
            if ($this->job instanceof SyncJob) {
                Log::error('Financiero settlement voucher failed: '.$e->getMessage(), $this->context());

                return;
            }

            throw $e;
        }

        $document->forceFill([
            'financiero_voucher_number' => $this->reversal ? $document->financiero_voucher_number : ($answer->body['numerotipo'] ?? $document->financiero_voucher_number),
            'financiero_synced_at' => now(),
            'financiero_sync_error' => null,
        ])->saveQuietly();
    }

    public function failed(Throwable $e): void
    {
        Log::error('Financiero settlement voucher gave up after '.$this->tries.' attempts: '.$e->getMessage(), $this->context());
    }

    /**
     * @return array<string, mixed>
     */
    private function context(): array
    {
        return [
            'document' => $this->document::class,
            'consecutive' => $this->document->consecutive,
            'reversal' => $this->reversal,
        ];
    }
}
