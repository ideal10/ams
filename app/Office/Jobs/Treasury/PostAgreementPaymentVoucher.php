<?php

namespace App\Office\Jobs\Treasury;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Services\Financiero\Treasury\FinancieroAgreementPaymentVoucher;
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
 * Posts an agreement payment's accounting (or its reversal) to Financiero.
 *
 * Runs on the queue, after the payment's transaction has committed, so a slow
 * or unavailable Financiero never delays recording the payment at the desk.
 * Financiero treats both calls as idempotent on the payment consecutive, so
 * retries are safe. The outcome of every attempt is stored on the payment
 * (`financiero_*` columns), where the agreement screen reads it.
 *
 * Used while the tenant has the posting log off (`TenantFeature::FinancieroPostingLog`).
 * Once it is on, a job still in the queue hands its booking to the posting log
 * instead. Remove when every tenant has the posting log on and no such job can
 * be left in a queue.
 */
class PostAgreementPaymentVoucher implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public AgreementPayment $payment, public bool $reversal = false) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(FinancieroAgreementPaymentVoucher $voucher, FinancieroPostingRecorder $postings, FinancieroApiClient $client): void
    {
        if (TenantFeature::FinancieroPostingLog->active()) {
            $postings->queueFromLegacyJob($this->payment, $this->reversal ? FinancieroPostingOperation::VOUCHER_REVERSAL : FinancieroPostingOperation::VOUCHER);

            return;
        }

        $payment = $this->payment->fresh();

        // A payment reversed before its voucher went out has nothing to post; the reversal job covers any partial post.
        if ($payment === null || (! $this->reversal && $payment->reversed_at !== null)) {
            return;
        }

        try {
            $answer = $client->send($this->reversal ? $voucher->reversal($payment) : $voucher->voucher($payment));

            if (! $answer->isDone()) {
                throw new BridgeException($answer);
            }
        } catch (Throwable $e) {
            $payment->forceFill(['financiero_sync_error' => $e->getMessage()])->saveQuietly();

            // A synchronous queue has no retry; surfacing the error there would only fail the caller.
            if ($this->job instanceof SyncJob) {
                Log::error('Financiero agreement payment voucher failed: '.$e->getMessage(), ['payment_consecutive' => $payment->consecutive]);

                return;
            }

            throw $e;
        }

        $payment->forceFill([
            'financiero_receipt_ids' => $this->reversal ? null : ($answer->body['id_recibos'] ?? []),
            'financiero_synced_at' => now(),
            'financiero_sync_error' => null,
        ])->saveQuietly();
    }

    public function failed(Throwable $e): void
    {
        Log::error('Financiero agreement payment voucher gave up after '.$this->tries.' attempts: '.$e->getMessage(), [
            'payment_consecutive' => $this->payment->consecutive,
        ]);
    }
}
