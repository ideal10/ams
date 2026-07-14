<?php

namespace App\Private\Services\Treasury;

use Illuminate\Database\Eloquent\Model;

/**
 * Payment Reconciliation Service
 *
 * Single place responsible for flipping a payable document's (`Invoice`,
 * `AuthorizedInvoice`, ...) paid state. Shared by every payment channel —
 * cash-desk receipts (`PaymentReceipt`) today, electronic payments
 * (`ElectronicPayment`) as well — so "what does it mean for a document to be
 * paid" is defined once regardless of which channel paid it.
 */
class PaymentReconciliationService
{
    public function markPaid(Model $payable): void
    {
        $payable->forceFill(['paid_at' => $payable->paid_at ?? now()])->save();
    }

    public function markUnpaid(Model $payable): void
    {
        $payable->forceFill(['paid_at' => null])->save();
    }
}
