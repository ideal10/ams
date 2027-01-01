<?php

namespace App\Office\Enums\Treasury;

/**
 * What AMS and Financiero do not say alike of a document.
 */
enum FinancieroDifferenceKind: string
{
    case INVOICE_MISSING = 'invoice_missing';
    case INVOICE_STATE = 'invoice_state';
    case INVOICE_AMOUNT = 'invoice_amount';
    case INVOICE_ONLY_IN_FINANCIERO = 'invoice_only_in_financiero';
    case BOOKING_MISSING = 'booking_missing';
    case BOOKING_REVERSED_ONLY_THERE = 'booking_reversed_only_there';
    case BOOKING_ACTIVE_AFTER_REVERSAL = 'booking_active_after_reversal';
    case BOOKING_AMOUNT = 'booking_amount';
    case DEBIT_NOT_RECEIPT = 'debit_not_receipt';
    case RECEIPT_UNKNOWN_TO_AMS = 'receipt_unknown_to_ams';
    case PAYMENT_WITHOUT_RECEIPT = 'payment_without_receipt';
    case DOUBLE_RECEIPT = 'double_receipt';
    case DOUBLE_PAYMENT = 'double_payment';
    case AGREEMENT_BRIDGE_NOT_ZERO = 'agreement_bridge_not_zero';

    /**
     * Whether only Financiero's copy of an invoice is wrong, which AMS sends again.
     */
    public function isOfCopy(): bool
    {
        return in_array($this, [self::INVOICE_MISSING, self::INVOICE_STATE, self::INVOICE_AMOUNT], true);
    }

    /**
     * Whether AMS has a message that repairs it. The others are corrected by
     * hand, on the side that is wrong.
     */
    public function isRepairable(): bool
    {
        return $this->isOfCopy() || in_array($this, [self::BOOKING_MISSING, self::BOOKING_REVERSED_ONLY_THERE, self::BOOKING_ACTIVE_AFTER_REVERSAL], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::INVOICE_MISSING => 'La factura no está en Financiero',
            self::INVOICE_STATE => 'La factura tiene otro estado en Financiero',
            self::INVOICE_AMOUNT => 'La factura tiene otro valor en Financiero',
            self::INVOICE_ONLY_IN_FINANCIERO => 'La factura solo está en Financiero',
            self::BOOKING_MISSING => 'No está contabilizado en Financiero',
            self::BOOKING_REVERSED_ONLY_THERE => 'Su comprobante está anulado en Financiero',
            self::BOOKING_ACTIVE_AFTER_REVERSAL => 'Sigue contabilizado en Financiero y en AMS no está vigente',
            self::BOOKING_AMOUNT => 'Está contabilizado por otro valor',
            self::DEBIT_NOT_RECEIPT => 'El comprobante no cuadra con el recibo',
            self::RECEIPT_UNKNOWN_TO_AMS => 'AMS no conoce este recibo de caja',
            self::PAYMENT_WITHOUT_RECEIPT => 'El pago no tiene un recibo de caja vigente en Financiero',
            self::DOUBLE_RECEIPT => 'El documento tiene dos recibos de caja',
            self::DOUBLE_PAYMENT => 'El documento está pagado dos veces',
            self::AGREEMENT_BRIDGE_NOT_ZERO => 'El acuerdo pagado no deja en cero la cuenta puente',
        };
    }
}
