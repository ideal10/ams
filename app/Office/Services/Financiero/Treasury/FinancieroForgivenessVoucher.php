<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\Messages\ForgivenessVoucher;
use App\Office\Services\Financiero\Bridge\Messages\ForgivenessVoucherReversal;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;

/**
 * Builds the messages that book a forgiveness (prescripción, legacy voucher type
 * 18) in Financiero, which remains the system of record for treasury accounting,
 * and that undo it: one line per forgiven fiscal year and concept, from the
 * assessments the forgiveness is linked to.
 */
class FinancieroForgivenessVoucher
{
    /**
     * @param  int  $bookingCycle  how many times it was booked and reversed before
     * @param  string|null  $userDocument  the identification number of the staff user behind it, whose period Financiero checks
     *
     * @throws BridgeException when its years do not add up to its amount
     */
    public function voucher(Forgiveness $forgiveness, int $bookingCycle = 0, ?string $userDocument = null): ForgivenessVoucher
    {
        $property = $forgiveness->property;
        $amount = MoneyFactory::toWholeUnitDecimalString($forgiveness->amount ?? MoneyFactory::zero());
        $assessments = YearAmounts::assessments(VoucherAmounts::of($forgiveness));

        VoucherAmounts::assertAddUp($assessments, ['el total del documento' => $amount]);

        return new ForgivenessVoucher(
            forgivenessConsecutive: (int) $forgiveness->consecutive,
            bookingCycle: $bookingCycle,
            cadastralCode: $property?->cadastral_code,
            ownerIdentification: $property?->owners()->mainAsOf(! empty($forgiveness->years) ? max($forgiveness->years) : LocalDate::at()->year)->first()?->identification_number,
            date: LocalDate::of($forgiveness->created_at),
            amount: $amount,
            assessments: $assessments,
            userDocument: $userDocument,
        );
    }

    public function reversal(Forgiveness $forgiveness, int $bookingCycle = 0, ?string $userDocument = null): ForgivenessVoucherReversal
    {
        return new ForgivenessVoucherReversal((int) $forgiveness->consecutive, $bookingCycle, $userDocument);
    }
}
