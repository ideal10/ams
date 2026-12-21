<?php

namespace App\Office\Jobs\Treasury;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Financiero\Handlers\ElectronicPaymentVoucherHandler;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Posts a succeeded electronic payment's accounting voucher to Financiero.
 *
 * Runs on the queue, after the payment's transaction has committed, so a slow
 * or unavailable Financiero never delays or fails the gateway notification.
 * Financiero treats the call as idempotent on the payment id, so retries are
 * safe. Each attempt is recorded on the payment (`financiero_voucher` service
 * data), which `treasury:list-unposted-vouchers` reads after the fact.
 *
 * Used while the tenant has the posting log off (`TenantFeature::FinancieroPostingLog`).
 * Once it is on, a job still in the queue hands its booking to the posting log
 * instead. Remove when every tenant has the posting log on and no such job can
 * be left in a queue.
 */
class PostElectronicPaymentVoucher implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Key under which each attempt is stored in the payment's service data. */
    public const SERVICE_DATA_ACTION = 'financiero_voucher';

    public int $tries = 5;

    public function __construct(public ElectronicPayment $electronicPayment) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(FinancieroElectronicPaymentVoucher $voucher, FinancieroPostingRecorder $postings): void
    {
        if (TenantFeature::FinancieroPostingLog->active()) {
            $postings->queueFromLegacyJob($this->electronicPayment, FinancieroPostingOperation::VOUCHER);

            return;
        }

        $payment = $this->electronicPayment->fresh();

        if ($payment === null || $payment->status !== TransactionStatus::SUCCEEDED) {
            return;
        }

        try {
            if (! $voucher->post($payment)) {
                return;
            }
        } catch (Throwable $e) {
            $this->record($payment, ['posted' => false, 'attempt' => $this->attempts(), 'error' => $e->getMessage()]);

            // A synchronous queue has no retry; surfacing the error there would only fail the caller.
            if ($this->job instanceof SyncJob) {
                Log::error('Financiero electronic payment voucher failed: '.$e->getMessage(), ['electronic_payment_id' => $payment->id]);

                return;
            }

            throw $e;
        }

        $this->record($payment, ['posted' => true, 'attempt' => $this->attempts()]);
    }

    public function failed(Throwable $e): void
    {
        Log::error('Financiero electronic payment voucher gave up after '.$this->tries.' attempts: '.$e->getMessage(), [
            'electronic_payment_id' => $this->electronicPayment->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function record(ElectronicPayment $payment, array $result): void
    {
        $payment->insertServiceData(self::SERVICE_DATA_ACTION, $result);
        $payment->save();
    }
}
