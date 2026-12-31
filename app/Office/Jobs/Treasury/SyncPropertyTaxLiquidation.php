<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The copy Financiero keeps of an invoice.
 * Nothing queues it any more: it only hands what a job queued before the
 * bridge asked for to the posting log. Remove in the next release.
 */
class SyncPropertyTaxLiquidation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public int $invoiceConsecutive) {}

    public function handle(FinancieroPostingRecorder $postings): void
    {
        $postings->syncNumber($this->invoiceConsecutive);
    }
}
