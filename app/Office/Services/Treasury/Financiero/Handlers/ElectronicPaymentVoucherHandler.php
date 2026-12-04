<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use Throwable;

/**
 * A succeeded electronic payment's voucher: a property tax invoice's
 * accounting breakdown, or an ICA installment's cash receipt. Financiero has
 * no reversal for these; one is a manual booking.
 */
class ElectronicPaymentVoucherHandler implements FinancieroPostingHandler
{
    /** Key under which each attempt is also kept in the payment's service data. */
    public const SERVICE_DATA_ACTION = 'financiero_voucher';

    public function __construct(private FinancieroElectronicPaymentVoucher $voucher) {}

    public function supports(FinancieroPosting $posting): bool
    {
        return $posting->postable_type === (new ElectronicPayment)->getMorphClass()
            && $posting->operation === FinancieroPostingOperation::VOUCHER;
    }

    public function send(FinancieroPosting $posting): ?array
    {
        $payment = $posting->loadPostable();

        if (! $payment instanceof ElectronicPayment || $payment->status !== TransactionStatus::SUCCEEDED) {
            return null;
        }

        return $this->voucher->post($payment);
    }

    public function recordOutcome(FinancieroPosting $posting, ?array $response, ?Throwable $error): void
    {
        $payment = $posting->loadPostable();

        if (! $payment instanceof ElectronicPayment || ($error === null && $response === null)) {
            return;
        }

        $payment->insertServiceData(self::SERVICE_DATA_ACTION, $error === null
            ? ['posted' => true, 'attempt' => $posting->attempts]
            : ['posted' => false, 'attempt' => $posting->attempts, 'error' => $error->getMessage()]);
        $payment->save();
    }
}
