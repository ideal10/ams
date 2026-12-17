<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use RuntimeException;
use Throwable;

/**
 * A succeeded electronic payment's voucher: a property tax invoice's
 * accounting breakdown, or an ICA installment's cash receipt; and its reversal
 * once the payment is no longer succeeded. The booking cycle tells Financiero
 * apart a late replay from a payment that succeeded again.
 */
class ElectronicPaymentVoucherHandler implements FinancieroPostingHandler
{
    /** Key under which each attempt is also kept in the payment's service data. */
    public const SERVICE_DATA_ACTION = 'financiero_voucher';

    public const REVERSAL_SERVICE_DATA_ACTION = 'financiero_voucher_reversal';

    public function __construct(private FinancieroElectronicPaymentVoucher $voucher) {}

    public function supports(FinancieroPosting $posting): bool
    {
        return $posting->postable_type === (new ElectronicPayment)->getMorphClass()
            && $posting->operation !== FinancieroPostingOperation::MANUAL_BOOKING;
    }

    public function send(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?array
    {
        $payment = $posting->loadPostable();

        if (! $payment instanceof ElectronicPayment) {
            return null;
        }

        if ($posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL) {
            return $this->voucher->reverse($payment, $posting->booking_cycle, $triggeredBy?->identification_number);
        }

        if ($payment->status !== TransactionStatus::SUCCEEDED) {
            return null;
        }

        $response = $this->voucher->post($payment, $posting->booking_cycle);

        // Nothing was booked, yet the payment stands: AMS and Financiero disagree on how many times it was reversed.
        if (($response['already_reversed'] ?? false) === true) {
            throw new RuntimeException("Financiero booked nothing: it has booking cycle {$posting->booking_cycle} of this payment as already reversed.");
        }

        return $response;
    }

    public function recordOutcome(FinancieroPosting $posting, ?array $response, ?Throwable $error): void
    {
        $payment = $posting->loadPostable();

        if (! $payment instanceof ElectronicPayment || ($error === null && $response === null)) {
            return;
        }

        $action = $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL ? self::REVERSAL_SERVICE_DATA_ACTION : self::SERVICE_DATA_ACTION;

        $payment->insertServiceData($action, $error === null
            ? ['posted' => true, 'attempt' => $posting->attempts]
            : ['posted' => false, 'attempt' => $posting->attempts, 'error' => $error->getMessage()]);
        $payment->save();
    }
}
