<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Treasury\FinancieroIcaTaxPosting;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Financiero\FinancieroPostingUser;

/**
 * An ICA declaration's accrual (or, for a correction, the adjustment by the
 * difference against the version it replaces), its void, and a payment
 * slip's receipt.
 */
class IcaTaxPostingHandler implements FinancieroPostingHandler
{
    public function __construct(
        private FinancieroIcaTaxPosting $posting,
        private FinancieroPostingRecorder $recorder,
        private FinancieroPostingUser $user,
    ) {}

    public function supports(FinancieroPosting $posting): bool
    {
        return in_array($posting->postable_type, [(new Declaration)->getMorphClass(), (new PaymentSlip)->getMorphClass()], true);
    }

    public function message(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?BridgeMessage
    {
        $document = $posting->loadPostable();
        $key = $posting->idempotency_key;
        $userDocument = $this->user->document($posting, $triggeredBy);

        if ($document instanceof PaymentSlip) {
            return $this->posting->receipt($document, $key, $userDocument);
        }

        // One voided before it went out has nothing to post; its void covers any partial post.
        if (! $document instanceof Declaration
            || ($posting->operation === FinancieroPostingOperation::VOUCHER && $document->status === DeclarationStatus::VOIDED)) {
            return null;
        }

        return $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL
            ? $this->posting->void($document, $key, $this->recorder->latest($document, FinancieroPostingOperation::VOUCHER)?->idempotency_key, $userDocument)
            : $this->posting->declaration($document, $key, $userDocument);
    }

    public function recordOutcome(FinancieroPosting $posting, BridgeAnswer $answer): void
    {
        // The posting log is the only record ICA keeps of its bookings.
    }
}
