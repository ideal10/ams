<?php

namespace App\Office\Services\Treasury\Financiero\Handlers;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Financiero\Treasury\FinancieroExemptionVoucher;
use App\Office\Services\Financiero\Treasury\FinancieroForgivenessVoucher;
use App\Office\Services\Treasury\Financiero\FinancieroPostingUser;
use Throwable;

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

    public function send(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?array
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
            ? $voucher->reverse($document, $userDocument)
            : $voucher->post($document, $userDocument);
    }

    public function recordOutcome(FinancieroPosting $posting, ?array $response, ?Throwable $error): void
    {
        $document = $posting->loadPostable();

        if (! ($document instanceof Forgiveness || $document instanceof Exemption)) {
            return;
        }

        if ($error !== null) {
            $document->forceFill(['financiero_sync_error' => $error->getMessage()])->saveQuietly();

            return;
        }

        $document->forceFill([
            'financiero_voucher_number' => $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL
                ? $document->financiero_voucher_number
                : ($response['numerotipo'] ?? $document->financiero_voucher_number),
            'financiero_synced_at' => now(),
            'financiero_sync_error' => null,
        ])->saveQuietly();
    }
}
