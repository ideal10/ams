<?php

namespace App\Office\Services\Financiero\Bridge\Inbound;

use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Treasury\PaymentReconciliationService;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;

/**
 * The invoices Financiero's messages name, by kind and number.
 */
class InboundDocuments
{
    /** The rule for a `document_type`, which is a kind of `InvoiceSeries`. */
    public const string TYPE_RULE = 'in:'.InvoiceSeries::KIND_INVOICE.','.InvoiceSeries::KIND_AUTHORIZED_INVOICE;

    public function __construct(private PaymentReconciliationService $payments) {}

    /**
     * The document with its current values and locked, so that nothing pays or
     * annuls it before this message is done with it.
     */
    public function locked(string $type, int $consecutive): Invoice|AuthorizedInvoice|null
    {
        return InvoiceSeries::MODELS[$type]::query()->where('consecutive', $consecutive)->lockForUpdate()->first();
    }

    /**
     * That it is already paid, and by what, for staff to find both payments.
     */
    public function paid(Invoice|AuthorizedInvoice $document): InboundRefusal
    {
        $payment = $this->payments->standingPayment($document);

        return InboundRefusal::because('data.document_paid', match (true) {
            $payment === null => null,
            $payment instanceof PaymentReceipt => "El documento ya está pagado con el recibo Nro. {$payment->consecutive} de AMS".($payment->financiero_receipt_number === null ? '.' : " (recibo de caja Nro. {$payment->financiero_receipt_number} de Financiero)."),
            default => 'El documento ya está pagado en línea ('.trim("{$payment->provider} ".($payment->service_transaction_id ?? $payment->id)).').',
        }, ['paid_by' => $payment instanceof PaymentReceipt ? 'payment_receipt' : ($payment === null ? null : 'electronic_payment')]);
    }
}
