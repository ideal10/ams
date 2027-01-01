<?php

namespace App\Office\Models\Treasury\PropertyTax\Concerns;

use App\Models\Concerns\AuditContext;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Traits\HasElectronicPayments;
use Carbon\CarbonInterface;
use Spatie\Activitylog\Models\Activity;

/**
 * What `Invoice` and `AuthorizedInvoice` share: citizens pay them online, so
 * one with a payment in progress cannot be annulled either. Financiero keeps a
 * copy of both, which follows them.
 *
 * A payment made before the annulment may arrive after it. The document is
 * then paid and its annulment suspended, until no payment of it stands.
 *
 * @property CarbonInterface|null $suspended_annulled_at When it had been annulled, while a payment keeps that from counting
 */
trait IsPayableInvoice
{
    use HasAnnulment, HasElectronicPayments {
        HasAnnulment::annulmentBlockedReason as private paidReason;
    }

    protected function initializeIsPayableInvoice(): void
    {
        $this->mergeCasts(['suspended_annulled_at' => 'datetime']);
    }

    /**
     * It was paid after all. Called with the row locked, before it is marked
     * paid, and saves nothing.
     */
    public function suspendAnnulment(): void
    {
        $this->forceFill(['suspended_annulled_at' => $this->annulled_at, 'annulled_at' => null]);
    }

    /**
     * Saves it without the payment that was undone, and annulled again, since
     * the day it first was, when that payment had suspended its annulment. The
     * audit trail says who had annulled it. Called with the row locked.
     */
    public function saveUnpaid(): void
    {
        $this->forceFill(['paid_at' => null]);

        if ($this->suspended_annulled_at === null) {
            $this->save();

            return;
        }

        $this->forceFill(['annulled_at' => $this->suspended_annulled_at, 'suspended_annulled_at' => null]);

        $annulment = Activity::query()
            ->whereMorphedTo('subject', $this)
            ->whereNotNull('attribute_changes->attributes->annulled_at')
            ->whereNull('attribute_changes->old->suspended_annulled_at')
            ->latest('id')
            ->first(['causer_type', 'causer_id']);

        AuditContext::scope(['annulment_resumed' => true, 'annulled_by' => $annulment?->only(['causer_type', 'causer_id'])], fn () => $this->save());
    }

    protected function annulmentBlockedReason(): ?string
    {
        return $this->paidReason() ?? ($this->hasOpenElectronicPayment()
            ? 'exceptions.office.treasury.property_tax.cannot_annul_invoice_with_open_payment'
            : null);
    }

    protected function annulmentChanged(): void
    {
        app(FinancieroPostingRecorder::class)->sync($this);
    }
}
