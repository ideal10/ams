<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * An electronic payment's voucher.
 * Nothing queues it any more: it only hands what a job queued before the
 * bridge asked for to the posting log. Remove in the next release.
 */
class PostElectronicPaymentVoucher implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public ElectronicPayment $electronicPayment) {}

    public function handle(FinancieroPostingRecorder $postings): void
    {
        $postings->queueFromLegacyJob($this->electronicPayment, FinancieroPostingOperation::VOUCHER);
    }
}
