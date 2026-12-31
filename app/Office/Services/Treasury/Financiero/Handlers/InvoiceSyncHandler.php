<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Bridge\Messages\InvoiceSyncDeleted;
use App\Office\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;

/**
 * The copy Financiero keeps of an invoice, as the invoice is when it goes out.
 */
class InvoiceSyncHandler implements FinancieroPostingHandler
{
    public function __construct(private FinancieroPropertyTaxLiquidation $liquidation, private FinancieroPostingRecorder $postings) {}

    public function supports(FinancieroPosting $posting): bool
    {
        return $posting->operation === FinancieroPostingOperation::SYNC;
    }

    public function message(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): BridgeMessage
    {
        $invoice = $posting->loadPostable();

        return $invoice instanceof Invoice || $invoice instanceof AuthorizedInvoice
            ? $this->liquidation->message($invoice, $posting->booking_cycle)
            : new InvoiceSyncDeleted(
                $posting->postable_type ?? (new Invoice)->getMorphClass(),
                $posting->postable_id,
                (int) $posting->document_number,
                $posting->booking_cycle,
            );
    }

    public function recordOutcome(FinancieroPosting $posting, BridgeAnswer $answer): void {}

    /**
     * Financiero holding this revision or a later one with other content means
     * AMS was restored from a backup and is counting again: the invoice goes
     * out once more, above what Financiero holds. Called before the answer is
     * written on the posting, so a worker that dies in between leaves it to
     * the sweep instead of done with nothing after it.
     */
    public function catchUp(FinancieroPosting $posting, BridgeAnswer $answer): void
    {
        $held = $answer->outcome === 'superseded' ? (int) ($answer->body['revision'] ?? 0) : 0;

        if ($held >= $posting->booking_cycle && ! FinancieroPosting::query()->syncsOf($posting->document_number)->where('booking_cycle', '>', $posting->booking_cycle)->exists()) {
            $this->postings->syncNumber((int) $posting->document_number, atLeast: $held + 1);
        }
    }
}
