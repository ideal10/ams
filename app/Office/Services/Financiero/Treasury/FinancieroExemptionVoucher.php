<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Services\Financiero\Bridge\Messages\ExemptionVoucher;
use App\Office\Services\Financiero\Bridge\Messages\ExemptionVoucherReversal;
use App\Office\Support\Money\MoneyFactory;

/**
 * Builds the messages that book an exoneración (legacy voucher type 32) or an
 * exento (type 33) in Financiero, which remains the system of record for treasury
 * accounting, and that undo it: one line per exempted fiscal year and concept,
 * from the assessments the exemption is linked to.
 */
class FinancieroExemptionVoucher
{
    /**
     * @param  int  $bookingCycle  how many times it was booked and reversed before
     * @param  string|null  $userDocument  the identification number of the staff user behind it, whose period Financiero checks
     */
    public function voucher(Exemption $exemption, int $bookingCycle = 0, ?string $userDocument = null): ExemptionVoucher
    {
        $property = $exemption->property;
        $amount = $exemption->amount ?? MoneyFactory::zero();

        return new ExemptionVoucher(
            kind: $exemption->kind->value,
            voucherType: $exemption->kind->voucherType(),
            exemptionConsecutive: (int) $exemption->consecutive,
            bookingCycle: $bookingCycle,
            cadastralCode: $property?->cadastral_code,
            ownerIdentification: $property?->owners()->mainAsOf(! empty($exemption->years) ? max($exemption->years) : now()->year)->first()?->identification_number,
            date: $exemption->created_at->format('Y-m-d'),
            amount: MoneyFactory::toWholeUnitDecimalString($amount),
            assessments: FinancieroElectronicPaymentVoucher::reconcileDetailTotals(
                FinancieroElectronicPaymentVoucher::assessmentsPayload(
                    $exemption->assessments()->with('details')->orderBy('fiscal_year')->get(),
                ),
                MoneyFactory::ceilToMajorUnit($amount),
            ),
            userDocument: $userDocument,
        );
    }

    public function reversal(Exemption $exemption, int $bookingCycle = 0, ?string $userDocument = null): ExemptionVoucherReversal
    {
        return new ExemptionVoucherReversal($exemption->kind->value, (int) $exemption->consecutive, $bookingCycle, $userDocument);
    }
}
