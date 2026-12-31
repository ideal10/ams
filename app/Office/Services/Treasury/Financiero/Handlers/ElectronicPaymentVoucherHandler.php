<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeMessage;
use App\Office\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingUser;

/**
 * A succeeded electronic payment's voucher: a property tax invoice's
 * accounting breakdown, or an ICA installment's cash receipt; and its reversal
 * once the payment is no longer succeeded. The booking cycle tells Financiero
 * apart a late replay from a payment that succeeded again.
 */
class ElectronicPaymentVoucherHandler implements FinancieroPostingHandler
{
    /** Key under which each outcome is also kept in the payment's service data. */
    public const SERVICE_DATA_ACTION = 'financiero_voucher';

    public const REVERSAL_SERVICE_DATA_ACTION = 'financiero_voucher_reversal';

    public function __construct(private FinancieroElectronicPaymentVoucher $voucher, private FinancieroPostingUser $user) {}

    public function supports(FinancieroPosting $posting): bool
    {
        return $posting->postable_type === (new ElectronicPayment)->getMorphClass()
            && $posting->operation !== FinancieroPostingOperation::MANUAL_BOOKING;
    }

    public function message(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?BridgeMessage
    {
        $payment = $posting->loadPostable();
        $isReversal = $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL;

        if (! $payment instanceof ElectronicPayment || (! $isReversal && $payment->status !== TransactionStatus::SUCCEEDED)) {
            return null;
        }

        $userDocument = $this->user->document($posting, $triggeredBy);

        return $isReversal
            ? $this->voucher->reversal($payment, $posting->booking_cycle, $userDocument)
            : $this->voucher->voucher($payment, $posting->booking_cycle, $userDocument);
    }

    public function recordOutcome(FinancieroPosting $posting, BridgeAnswer $answer): void
    {
        $payment = $posting->loadPostable();

        if (! $payment instanceof ElectronicPayment) {
            return;
        }

        $isReversal = $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL;
        $payable = $payment->settledPayable();

        if ($answer->isDone() && $payable instanceof IcaPayment) {
            $payable->forceFill(['financiero_receipt_id' => $isReversal ? null : ($answer->body['id_recibos'] ?? null)])->save();
        }

        $action = $isReversal ? self::REVERSAL_SERVICE_DATA_ACTION : self::SERVICE_DATA_ACTION;

        // Tries have no limit, and each one is already on the posting: the payment only keeps what changes.
        if (! $answer->isDone() && ($payment->serviceDataFor($action)['error'] ?? null) === $answer->message) {
            return;
        }

        $payment->insertServiceData($action, $answer->isDone()
            ? ['posted' => true, 'attempt' => $posting->attempts]
            : ['posted' => false, 'attempt' => $posting->attempts, 'error' => $answer->message]);
        $payment->save();
    }
}
