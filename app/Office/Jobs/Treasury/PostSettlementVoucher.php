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
 * Hands a forgiveness's or an exemption's voucher (or its reversal) to the
 * Financiero posting log.
 *
 * @deprecated Kept only so jobs queued before the posting log existed still
 *             run; new code records a posting through `FinancieroPostingRecorder`.
 *             Remove once no such job can be left in a queue.
 */
class PostSettlementVoucher implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Forgiveness|Exemption $document, public bool $reversal = false) {}

    public function handle(FinancieroPostingRecorder $postings): void
    {
        $postings->queueFromLegacyJob($this->document, $this->reversal ? FinancieroPostingOperation::VOUCHER_REVERSAL : FinancieroPostingOperation::VOUCHER);
    }
}
