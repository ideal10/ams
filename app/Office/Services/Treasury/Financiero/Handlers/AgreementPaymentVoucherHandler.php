<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Financiero\Treasury\FinancieroAgreementPaymentVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingUser;
use Throwable;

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

    public function send(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?array
    {
        $payment = $posting->loadPostable();

        // A payment reversed before its voucher went out has nothing to post; its reversal posting covers any partial post.
        if (! $payment instanceof AgreementPayment
            || ($posting->operation === FinancieroPostingOperation::VOUCHER && $payment->reversed_at !== null)) {
            return null;
        }

        $userDocument = $this->user->document($posting, $triggeredBy);

        return $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL
            ? $this->voucher->reverse($payment, $userDocument)
            : $this->voucher->post($payment, $userDocument);
    }

    public function recordOutcome(FinancieroPosting $posting, ?array $response, ?Throwable $error): void
    {
        $payment = $posting->loadPostable();

        if (! $payment instanceof AgreementPayment) {
            return;
        }

        if ($error !== null) {
            $payment->forceFill(['financiero_sync_error' => $error->getMessage()])->saveQuietly();

            return;
        }

        $payment->forceFill([
            'financiero_receipt_ids' => $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL ? null : ($response['id_recibos'] ?? []),
            'financiero_synced_at' => now(),
            'financiero_sync_error' => null,
        ])->saveQuietly();
    }
}
