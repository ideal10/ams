<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Treasury\FinancieroExemptionVoucher;
use App\Office\Services\Financiero\Treasury\FinancieroForgivenessVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingUser;

/**
 * A forgiveness's or an exemption's voucher and its reversal.
 */
class SettlementVoucherHandler implements FinancieroPostingHandler
{
    public function __construct(private FinancieroPostingUser $user) {}

    public function supports(FinancieroPosting $posting): bool
    {
        return in_array($posting->postable_type, [(new Forgiveness)->getMorphClass(), (new Exemption)->getMorphClass()], true);
    }

    public function message(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?BridgeMessage
    {
        $document = $posting->loadPostable();

        // A document annulled before its voucher went out has nothing to post; its reversal posting covers any partial post.
        if (! ($document instanceof Forgiveness || $document instanceof Exemption)
            || ($posting->operation === FinancieroPostingOperation::VOUCHER && $document->isAnnulled())) {
            return null;
        }

        $voucher = $document instanceof Forgiveness
            ? app(FinancieroForgivenessVoucher::class)
            : app(FinancieroExemptionVoucher::class);
        $userDocument = $this->user->document($posting, $triggeredBy);

        return $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL
            ? $voucher->reversal($document, $posting->booking_cycle, $userDocument)
            : $voucher->voucher($document, $posting->booking_cycle, $userDocument);
    }

    public function recordOutcome(FinancieroPosting $posting, BridgeAnswer $answer): void
    {
        $document = $posting->loadPostable();

        if (! ($document instanceof Forgiveness || $document instanceof Exemption)) {
            return;
        }

        if (! $answer->isDone()) {
            $document->forceFill(['financiero_sync_error' => $answer->message])->saveQuietly();

            return;
        }

        $document->forceFill([
            'financiero_voucher_number' => $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL
                ? $document->financiero_voucher_number
                : ($answer->body['numerotipo'] ?? $document->financiero_voucher_number),
            'financiero_synced_at' => now(),
            'financiero_sync_error' => null,
        ])->saveQuietly();
    }
}
