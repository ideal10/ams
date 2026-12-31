<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\Messages\ElectronicPaymentVoucher;
use App\Office\Services\Financiero\Bridge\Messages\ElectronicPaymentVoucherReversal;
use App\Office\Services\Financiero\Bridge\Messages\IcaElectronicPaymentVoucher;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Money\Money;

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
     * @throws BridgeException when the document it settled is gone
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

    private function propertyTaxVoucher(ElectronicPayment $payment, Invoice|AuthorizedInvoice|Agreement $payable, int $bookingCycle, ?string $userDocument): ElectronicPaymentVoucher
    {
        $property = $payable->property;
        $administrativeCharge = $payable->administrative_charge ?? MoneyFactory::zero();

        return new ElectronicPaymentVoucher(
            electronicPaymentId: $payment->id,
            bookingCycle: $bookingCycle,
            payableType: $payable->getMorphClass(),
            payableConsecutive: (int) $payable->consecutive,
            cadastralCode: $property?->cadastral_code,
            payerIdentification: $property?->owners()->mainAsOf(max($payable->years))->first()?->identification_number,
            paymentProvider: $payment->provider,
            amount: MoneyFactory::toWholeUnitDecimalString($payment->amount),
            paidOn: LocalDate::of($payment->processed_at ?? $payment->created_at),
            debitAccount: EntitySetting::current()->bank_account,
            administrativeCharge: MoneyFactory::toWholeUnitDecimalString($administrativeCharge),
            assessments: self::reconcileDetailTotals(
                self::assessmentsPayload($payable->assessments),
                MoneyFactory::ceilToMajorUnit($payment->amount)->subtract(MoneyFactory::ceilToMajorUnit($administrativeCharge)),
            ),
            userDocument: $userDocument,
        );
    }

    /**
     * The per-fiscal-year amounts Financiero's predial accounting works from.
     *
     * @param  iterable<Assessment>  $assessments  with `details` loaded
     * @return list<array<string, mixed>>
     */
    public static function assessmentsPayload(iterable $assessments): array
    {
        return collect($assessments)->map(fn (Assessment $assessment) => [
            'fiscal_year' => (int) $assessment->fiscal_year,
            'details' => $assessment->details->map(fn (AssessmentDetail $detail) => self::balanceDetail([
                'type' => $detail->type,
                'gross_value' => MoneyFactory::toWholeUnitDecimalString($detail->gross_value ?? $detail->net_value ?? MoneyFactory::zero()),
                'net_value' => MoneyFactory::toWholeUnitDecimalString($detail->net_value ?? MoneyFactory::zero()),
                'incentive_discount' => MoneyFactory::toWholeUnitDecimalString($detail->incentive_discount ?? MoneyFactory::zero()),
                'interest' => MoneyFactory::toWholeUnitDecimalString($detail->interest ?? MoneyFactory::zero()),
                'interest_discount' => MoneyFactory::toWholeUnitDecimalString($detail->interest_discount ?? MoneyFactory::zero()),
                'total' => MoneyFactory::toWholeUnitDecimalString($detail->total),
            ]))->all(),
        ])->all();
    }

    /**
     * Makes a detail's whole-peso components add up to its whole-peso total
     * (`net_value + interest - interest_discount`). Ceiling each component on
     * its own can add a peso or two over the ceiled total, and Financiero
     * books the components while checking the total, so the receipt would not
     * match what was paid. Interest absorbs the difference, or the net value
     * when the detail has no interest.
     *
     * @param  array<string, mixed>  $detail  whole-peso strings, as built by `assessmentsPayload()`
     * @return array<string, mixed>
     */
    public static function balanceDetail(array $detail): array
    {
        $total = (int) $detail['total'];
        $net = (int) $detail['net_value'];
        $interest = (int) $detail['interest'];
        $discount = (int) $detail['interest_discount'];

        if ($interest > 0) {
            $netInterest = max(0, $total - $net);
            $net = $total - $netInterest;
            $interest = $netInterest + $discount;
        } else {
            $net = $total - ($interest - $discount);
        }

        return [...$detail, 'net_value' => (string) $net, 'interest' => (string) $interest];
    }

    /**
     * Makes the flattened `details[].total` values sum exactly to `$target`
     * (a whole-unit Money), same as `FinancieroPropertyTaxLiquidation`'s
     * per-year drift correction: ceiling each detail total independently can
     * drift a peso or two from the once-ceiled payment/administrative-charge
     * split, which Financiero rejects as "doesn't add up". The last detail
     * absorbs the difference.
     *
     * @param  list<array<string, mixed>>  $assessments  as returned by `assessmentsPayload()`
     * @return list<array<string, mixed>>
     */
    public static function reconcileDetailTotals(array $assessments, Money $target): array
    {
        $paths = [];

        foreach ($assessments as $assessmentIndex => $assessment) {
            foreach (array_keys($assessment['details']) as $detailIndex) {
                $paths[] = [$assessmentIndex, $detailIndex];
            }
        }

        if ($paths === []) {
            return $assessments;
        }

        $sum = array_sum(array_map(
            fn (array $path) => (int) $assessments[$path[0]]['details'][$path[1]]['total'],
            $paths,
        ));

        $drift = ((int) MoneyFactory::toWholeUnitDecimalString($target)) - $sum;

        [$lastAssessmentIndex, $lastDetailIndex] = $paths[array_key_last($paths)];
        $lastDetail = $assessments[$lastAssessmentIndex]['details'][$lastDetailIndex];
        $lastDetail['total'] = (string) ((int) $lastDetail['total'] + $drift);
        $assessments[$lastAssessmentIndex]['details'][$lastDetailIndex] = self::balanceDetail($lastDetail);

        return $assessments;
    }
}
