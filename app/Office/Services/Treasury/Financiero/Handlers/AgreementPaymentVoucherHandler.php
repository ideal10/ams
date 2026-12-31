<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Treasury\FinancieroAgreementPaymentVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingUser;

/**
 * An agreement payment's (abono's) voucher and its reversal.
 */
class AgreementPaymentVoucherHandler implements FinancieroPostingHandler
{
    public function __construct(private FinancieroAgreementPaymentVoucher $voucher, private FinancieroPostingUser $user) {}

    public function supports(FinancieroPosting $posting): bool
    {
        return $posting->postable_type === (new AgreementPayment)->getMorphClass();
    }

    public function message(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?BridgeMessage
    {
        $payment = $posting->loadPostable();

        // A payment reversed before its voucher went out has nothing to post; its reversal posting covers any partial post.
        if (! $payment instanceof AgreementPayment
            || ($posting->operation === FinancieroPostingOperation::VOUCHER && $payment->reversed_at !== null)) {
            return null;
        }

        $userDocument = $this->user->document($posting, $triggeredBy);

        return $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL
            ? $this->voucher->reversal($payment, $posting->booking_cycle, $userDocument)
            : $this->voucher->voucher($payment, $posting->booking_cycle, $userDocument);
    }

    public function recordOutcome(FinancieroPosting $posting, BridgeAnswer $answer): void
    {
        $payment = $posting->loadPostable();

        if (! $payment instanceof AgreementPayment) {
            return;
        }

        if (! $answer->isDone()) {
            $payment->forceFill(['financiero_sync_error' => $answer->message])->saveQuietly();

            return;
        }

        $payment->forceFill([
            'financiero_receipt_ids' => $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL ? null : ($answer->body['id_recibos'] ?? []),
            'financiero_synced_at' => now(),
            'financiero_sync_error' => null,
        ])->saveQuietly();
    }
}
