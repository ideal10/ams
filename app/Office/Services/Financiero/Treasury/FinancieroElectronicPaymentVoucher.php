<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\Messages\ElectronicPaymentVoucher;
use App\Office\Services\Financiero\Bridge\Messages\ElectronicPaymentVoucherReversal;
use App\Office\Services\Financiero\Bridge\Messages\IcaElectronicPaymentVoucher;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;

/**
 * Builds the messages that book an electronic payment in Financiero, which
 * remains the system of record for treasury accounting entries, and that undo
 * it. AMS's electronic-payment path creates its own `property_tax_invoices` row
 * with no Financiero write-back, so, unlike `FinancieroForgivenessVoucher`,
 * which references an existing Financiero record, this payload is
 * self-contained: Financiero has nothing to look up by legacy ID for an
 * AMS-originated payment.
 */
class FinancieroElectronicPaymentVoucher
{
    public static function supports(mixed $payable): bool
    {
        return $payable instanceof Invoice
            || $payable instanceof AuthorizedInvoice
            || $payable instanceof Agreement
            || $payable instanceof IcaPayment;
    }

    /**
     * @param  int  $bookingCycle  how many times this payment was booked and reversed before; Financiero books again only in a later cycle than the reversed one
     * @param  string|null  $userDocument  the identification number of the staff user behind it, whose period Financiero checks
     * @return ElectronicPaymentVoucher|IcaElectronicPaymentVoucher|null null when the payment settles nothing Financiero books here
     *
     * @throws BridgeException when the document it settled is gone, or its amounts do not add up to what was paid
     */
    public function voucher(ElectronicPayment $payment, int $bookingCycle = 0, ?string $userDocument = null): ElectronicPaymentVoucher|IcaElectronicPaymentVoucher|null
    {
        $payable = $payment->settledPayable();

        if ($payable === null && $payment->payable_id !== null) {
            throw BridgeException::refused('data.document_missing', 'El documento que este pago saldó ya no existe, así que no se puede armar su comprobante.');
        }

        if (! self::supports($payable)) {
            return null;
        }

        return $payable instanceof IcaPayment
            ? $this->icaVoucher($payment, $payable, $bookingCycle, $userDocument)
            : $this->propertyTaxVoucher($payment, $payable, $bookingCycle, $userDocument);
    }

    /**
     * Undoes what the voucher booked in the given cycle, of either kind.
     */
    public function reversal(ElectronicPayment $payment, int $bookingCycle = 0, ?string $userDocument = null): ElectronicPaymentVoucherReversal
    {
        return new ElectronicPaymentVoucherReversal($payment->id, $bookingCycle, $userDocument);
    }

    private function icaVoucher(ElectronicPayment $payment, IcaPayment $icaPayment, int $bookingCycle, ?string $userDocument): IcaElectronicPaymentVoucher
    {
        return new IcaElectronicPaymentVoucher(
            electronicPaymentId: $payment->id,
            bookingCycle: $bookingCycle,
            paymentProvider: $payment->provider,
            idIndustria: (int) $icaPayment->financiero_liquidation_id,
            installment: (int) $icaPayment->installment,
            amount: MoneyFactory::toWholeUnitDecimalString($payment->amount),
            paidOn: LocalDate::of($payment->processed_at ?? $payment->created_at),
            debitAccount: EntitySetting::current()->bank_account,
            userDocument: $userDocument,
        );
    }

    /**
     * @throws BridgeException
     */
    private function propertyTaxVoucher(ElectronicPayment $payment, Invoice|AuthorizedInvoice|Agreement $payable, int $bookingCycle, ?string $userDocument): ElectronicPaymentVoucher
    {
        $property = $payable->property;
        $yearAmounts = VoucherAmounts::of($payable);
        $assessments = YearAmounts::assessments($yearAmounts);
        $administrativeCharge = (string) array_sum(array_map(intval(...), array_column($yearAmounts, 'administrative_charge')));
        $amount = MoneyFactory::toWholeUnitDecimalString($payment->amount);

        VoucherAmounts::assertAddUp($assessments, [
            'el total del documento' => MoneyFactory::toWholeUnitDecimalString($payable instanceof Agreement ? $payable->total_amount : $payable->amount),
            'el valor pagado' => $amount,
        ], $administrativeCharge);

        return new ElectronicPaymentVoucher(
            electronicPaymentId: $payment->id,
            bookingCycle: $bookingCycle,
            payableType: $payable->getMorphClass(),
            payableConsecutive: (int) $payable->consecutive,
            cadastralCode: $property?->cadastral_code,
            payerIdentification: $property?->owners()->mainAsOf(max($payable->years))->first()?->identification_number,
            paymentProvider: $payment->provider,
            amount: $amount,
            paidOn: LocalDate::of($payment->processed_at ?? $payment->created_at),
            debitAccount: EntitySetting::current()->bank_account,
            administrativeCharge: $administrativeCharge,
            assessments: $assessments,
            userDocument: $userDocument,
        );
    }
}
