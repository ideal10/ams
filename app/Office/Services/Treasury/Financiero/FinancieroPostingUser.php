<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * The staff user Financiero is told about (`user_document`): it writes or undoes
 * a voucher only if that user's accounting period is open.
 */
class FinancieroPostingUser
{
    /**
     * The identification number to send: of whoever retries the posting, or
     * else of whoever made the change it books. Null when neither has one, and
     * then Financiero decides whether it needs it.
     */
    public function document(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): ?string
    {
        foreach ([$triggeredBy, $this->requester($posting)] as $user) {
            $document = trim((string) $user?->identification_number);

            if ($document !== '') {
                return $document;
            }
        }

        return null;
    }

    /**
     * Who made the change the posting books: created or restored the document,
     * or reversed or annulled it. Null when nobody is on record, as when
     * Financiero asked for it through the bridge.
     */
    public function requester(FinancieroPosting $posting): ?OfficeUser
    {
        if ($posting->requested_by !== null) {
            return $posting->requester;
        }

        // Postings from before `requested_by` are looked up on their ledger event, or else on the document.
        $userId = LedgerEvent::query()->where('posting_id', $posting->id)->latest('id')->value('created_by');

        if ($userId !== null) {
            return OfficeUser::query()->find($userId);
        }

        $document = $posting->loadPostable();

        return match (true) {
            $document === null => null,
            $document instanceof Declaration => OfficeUser::query()->find($posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL ? $document->voided_by : $document->filed_by),
            // Whoever recorded the payment, not whoever issued the slip; nobody when it was paid online.
            $document instanceof PaymentSlip => OfficeUser::query()->find($posting->transaction?->created_by),
            $posting->operation === FinancieroPostingOperation::VOUCHER_REVERSAL => $this->whoWithdrew($document),
            $document instanceof AgreementPayment => $document->officeUser,
            $document instanceof Forgiveness, $document instanceof Exemption => $document->creator,
            default => null,
        };
    }

    /**
     * Only the audit trail says who reversed or annulled a document back then.
     */
    private function whoWithdrew(Model $document): ?OfficeUser
    {
        $column = $document instanceof AgreementPayment ? 'reversed_at' : 'annulled_at';

        $causer = Activity::query()
            ->forSubject($document)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('event', 'updated')->whereNotNull("attribute_changes->attributes->{$column}"))
                // Annulling used to be a soft delete.
                ->orWhere('event', 'deleted'))
            ->latest('id')
            ->first()
            ?->causer;

        return $causer instanceof OfficeUser ? $causer : null;
    }
}
