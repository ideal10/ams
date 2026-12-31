<?php

namespace App\Office\Models\Treasury\PropertyTax\Concerns;

use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Traits\HasElectronicPayments;

/**
 * What `Invoice` and `AuthorizedInvoice` share: citizens pay them online, so
 * one with a payment in progress cannot be annulled either. Financiero keeps a
 * copy of both, which follows them.
 */
trait IsPayableInvoice
{
    use HasAnnulment, HasElectronicPayments {
        HasAnnulment::annulmentBlockedReason as private paidReason;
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
