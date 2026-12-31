<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * A forgiveness's or an exemption's voucher, or its reversal.
 * Nothing queues it any more: it only hands what a job queued before the
 * bridge asked for to the posting log. Remove in the next release.
 */
class PostSettlementVoucher implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public Forgiveness|Exemption $document, public bool $reversal = false) {}

    public function handle(FinancieroPostingRecorder $postings): void
    {
        $postings->queueFromLegacyJob($this->document, $this->reversal ? FinancieroPostingOperation::VOUCHER_REVERSAL : FinancieroPostingOperation::VOUCHER);
    }
}
