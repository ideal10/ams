<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\Messages\AgreementPaymentVoucher;
use App\Office\Services\Financiero\Bridge\Messages\AgreementPaymentVoucherReversal;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * Builds the messages that book an agreement payment ("abono") in Financiero,
 * which remains the system of record for treasury accounting, and that undo it.
 * Mirrors the v0.1 two-stage model: each abono moves money into the bridge
 * account, and every fiscal year the abono brings to fully covered gets its own
 * predial cash receipt against it.
 */
class FinancieroAgreementPaymentVoucher
{
    /**
     * @param  int  $bookingCycle  how many times it was booked and reversed before
     * @param  string|null  $userDocument  the identification number of the staff user behind it, whose period Financiero checks
     *
     * @throws BridgeException when its amounts do not add up
     */
    public function voucher(AgreementPayment $payment, int $bookingCycle = 0, ?string $userDocument = null): AgreementPaymentVoucher
    {
        $agreement = $payment->agreement;
        $property = $agreement->property;
        $settledYears = $payment->settled_years ?? [];
        $yearAmounts = VoucherAmounts::of($agreement);
        $settledAssessments = $this->assessments($yearAmounts, $settledYears);

        VoucherAmounts::assertAddUp($settledAssessments, []);

        return new AgreementPaymentVoucher(
            paymentConsecutive: (int) $payment->consecutive,
            bookingCycle: $bookingCycle,
            agreementConsecutive: (int) $agreement->consecutive,
            cadastralCode: $property?->cadastral_code,
            payerIdentification: $property?->owners()->mainAsOf(! empty($settledYears) ? max($settledYears) : LocalDate::at()->year)->first()?->identification_number,
            amount: MoneyFactory::toWholeUnitDecimalString($payment->amount),
            paidOn: $payment->paid_on?->format('Y-m-d') ?? LocalDate::of($payment->created_at),
            concept: $payment->concept ?? "Abono Nro. {$payment->consecutive} del acuerdo de pago predial Nro. {$agreement->consecutive}",
            paymentMethod: $payment->payment_method ?? 'bank',
            debitAccount: $payment->bank_account ?? EntitySetting::current()->bank_account,
            settledAssessments: $settledAssessments,
            agreement: $this->standing($agreement, $payment, $yearAmounts),
            userDocument: $userDocument,
        );
    }

    public function reversal(AgreementPayment $payment, int $bookingCycle = 0, ?string $userDocument = null): AgreementPaymentVoucherReversal
    {
        return new AgreementPaymentVoucherReversal((int) $payment->consecutive, $bookingCycle, $userDocument);
    }

    /**
     * Where the agreement stood once this payment was in, so Financiero can
     * prove its bridge account ends at zero. In whole pesos, as every payment
     * is booked.
     *
     * @param  list<array<string, int|string|null>>  $yearAmounts
     * @return array{total: string, paid_to_date: string, settled_to_date: string, is_final: bool}
     *
     * @throws BridgeException when the last payment does not leave everything paid and settled
     */
    private function standing(Agreement $agreement, AgreementPayment $payment, array $yearAmounts): array
    {
        $payments = $agreement->payments()->whereNull('reversed_at')->where('consecutive', '<=', $payment->consecutive)->get();
        $total = MoneyFactory::ceilToMajorUnit($agreement->total_amount);
        $paid = $payments->reduce(
            fn (Money $sum, AgreementPayment $payment): Money => $sum->add(MoneyFactory::ceilToMajorUnit($payment->amount)),
            MoneyFactory::zero(),
        );
        $settled = YearAmounts::total($this->ofYears($yearAmounts, $agreement->settledYears($payment)));
        $isFinal = $paid->greaterThanOrEqual($total);

        if ($isFinal && ! ($paid->equals($total) && $settled->equals($total))) {
            throw VoucherAmounts::mismatch(sprintf(
                'El acuerdo es de %s y con este abono, que es el último, se han pagado %s y saldado vigencias por %s.',
                ...array_map(MoneyFactory::toWholeUnitDecimalString(...), [$total, $paid, $settled]),
            ));
        }

        return [
            'total' => MoneyFactory::toWholeUnitDecimalString($total),
            'paid_to_date' => MoneyFactory::toWholeUnitDecimalString($paid),
            'settled_to_date' => MoneyFactory::toWholeUnitDecimalString($settled),
            'is_final' => $isFinal,
        ];
    }

    /**
     * @param  list<array<string, int|string|null>>  $yearAmounts
     * @param  array<int, int>  $years
     * @return list<array{fiscal_year: int, details: list<array<string, string>>}>
     */
    private function assessments(array $yearAmounts, array $years): array
    {
        return YearAmounts::assessments($this->ofYears($yearAmounts, $years));
    }

    /**
     * @param  list<array<string, int|string|null>>  $yearAmounts
     * @param  array<int, int>  $years
     * @return list<array<string, int|string|null>>
     */
    private function ofYears(array $yearAmounts, array $years): array
    {
        return array_values(array_filter($yearAmounts, fn (array $row): bool => in_array((int) $row['fiscal_year'], array_map(intval(...), $years), true)));
    }
}
