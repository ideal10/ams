<?php

namespace App\Private\Jobs\Treasury;

use App\Private\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use App\Private\Support\Treasury\PropertyTax\InvoiceSeries;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Brings Financiero's mirror of an invoice (`tesoliquidapredial*`), regular or
 * authorized, in line with the invoice as it is when the job runs.
 *
 * TRANSITIONAL, see `FinancieroPropertyTaxLiquidation`. It reads the invoice's
 * current state instead of carrying the event that queued it, so the jobs of a
 * burst (created, paid, annulled) can run in any order and still end in the
 * right state. Both Financiero calls are idempotent, so retries are safe.
 *
 * Runs on the queue, after the caller's transaction has committed, so a slow or
 * unavailable Financiero never delays invoice creation or a payment.
 */
class SyncPropertyTaxLiquidation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public int $invoiceConsecutive) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(FinancieroPropertyTaxLiquidation $liquidation): void
    {
        $invoice = InvoiceSeries::findByConsecutive($this->invoiceConsecutive, withTrashed: true);

        try {
            if ($invoice === null) {
                $this->annulMissingInvoice($liquidation);

                return;
            }

            $liquidation->upsert($invoice);
            $liquidation->setState($invoice, $liquidation->stateFor($invoice));
        } catch (RequestException $e) {
            // A 4xx means Financiero rejected the payload as invalid (e.g. a property with no
            // resolvable payer identification): retrying the same data will fail identically every
            // time, so don't burn the retry budget on it — log it as a data problem and move on.
            if ($e->response->clientError()) {
                Log::warning('Financiero liquidation sync rejected as invalid; not retrying: '.$e->getMessage(), [
                    'invoice_consecutive' => $this->invoiceConsecutive,
                ]);

                return;
            }

            $this->handleTransientFailure($e);
        } catch (Throwable $e) {
            $this->handleTransientFailure($e);
        }
    }

    private function handleTransientFailure(Throwable $e): void
    {
        // A synchronous queue has no retry; surfacing the error there would only fail the caller.
        if ($this->job instanceof SyncJob) {
            Log::error('Financiero liquidation sync failed: '.$e->getMessage(), ['invoice_consecutive' => $this->invoiceConsecutive]);

            return;
        }

        throw $e;
    }

    public function failed(Throwable $e): void
    {
        Log::error('Financiero liquidation sync gave up after '.$this->tries.' attempts: '.$e->getMessage(), [
            'invoice_consecutive' => $this->invoiceConsecutive,
        ]);
    }

    /**
     * A force-deleted invoice leaves nothing to mirror, only a liquidation to annul if it was ever sent.
     */
    private function annulMissingInvoice(FinancieroPropertyTaxLiquidation $liquidation): void
    {
        try {
            $liquidation->setStateByConsecutive($this->invoiceConsecutive, FinancieroPropertyTaxLiquidation::STATE_ANNULLED);
        } catch (RequestException $e) {
            if ($e->response->status() !== 404) {
                throw $e;
            }
        }
    }
}
