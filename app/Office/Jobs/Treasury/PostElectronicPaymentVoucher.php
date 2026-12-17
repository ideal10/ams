<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Financiero\Handlers\ElectronicPaymentVoucherHandler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Hands a succeeded electronic payment's voucher to the Financiero posting log.
 *
 * @deprecated Kept only so jobs queued before the posting log existed still
 *             run; new code records a posting through `FinancieroPostingRecorder`.
 *             Remove once no such job can be left in a queue.
 */
class PostElectronicPaymentVoucher implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @deprecated Use `ElectronicPaymentVoucherHandler::SERVICE_DATA_ACTION`. */
    public const SERVICE_DATA_ACTION = ElectronicPaymentVoucherHandler::SERVICE_DATA_ACTION;

    public function __construct(public ElectronicPayment $electronicPayment) {}

    public function handle(FinancieroPostingRecorder $postings): void
    {
        $postings->queueFromLegacyJob($this->electronicPayment, FinancieroPostingOperation::VOUCHER);
    }
}
