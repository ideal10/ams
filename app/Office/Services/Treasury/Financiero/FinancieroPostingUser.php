<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;

/**
 * The staff user Financiero is told about (`user_document`) when an abono or a
 * settlement is booked or reversed: it writes the voucher only if that user's
 * accounting period is open.
 */
class FinancieroPostingUser
{
    /**
     * The identification number to send: of whoever retries the posting, or
     * else of whoever made the change it books.
     *
     * @throws RuntimeException when neither has one; its message is shown to staff
     */
    public function document(FinancieroPosting $posting, ?OfficeUser $triggeredBy = null): string
    {
        $users = collect([$triggeredBy, $this->requester($posting)])->filter()->unique('id');
        $document = $users->map(fn (OfficeUser $user): string => trim((string) $user->identification_number))->first(fn (string $document): bool => $document !== '');

        if ($document !== null) {
            return $document;
        }

        throw new RuntimeException($users->isEmpty()
            ? 'Financiero exige el número de documento de quien hizo el cambio, y AMS no tiene registrado quién fue. Un usuario que tenga número de documento debe reintentar la contabilización.'
            : "Financiero exige el número de documento de quien hizo el cambio, y en AMS falta el de {$users->pluck('name')->implode(' y el de ')}. Complete el número de documento de ese usuario o pida a otro usuario que lo tenga que reintente la contabilización.");
    }

    /**
     * Who made the change the posting books: created or restored the document,
     * or reversed or annulled it. Null when nobody is on record, as when
     * Financiero asked for it through the bridge.
     */
    public function requester(FinancieroPosting $posting): ?OfficeUser
    {
        $userId = LedgerEvent::query()->where('posting_id', $posting->id)->latest('id')->value('created_by');

        if ($userId !== null) {
            return OfficeUser::query()->find($userId);
        }

        // Postings of documents from before the posting log have no event.
        $document = $posting->loadPostable();

        return match (true) {
            $document === null => null,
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
