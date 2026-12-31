<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Financiero\Bridge\Messages\AgreementPaymentVoucher;
use App\Office\Services\Financiero\Bridge\Messages\AgreementPaymentVoucherReversal;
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
     */
    public function voucher(AgreementPayment $payment, int $bookingCycle = 0, ?string $userDocument = null): AgreementPaymentVoucher
    {
        $agreement = $payment->agreement;
        $property = $agreement->property;
        $settledYears = $payment->settled_years ?? [];

        return new AgreementPaymentVoucher(
            paymentConsecutive: (int) $payment->consecutive,
            bookingCycle: $bookingCycle,
            agreementConsecutive: (int) $agreement->consecutive,
            cadastralCode: $property?->cadastral_code,
            payerIdentification: $property?->owners()->mainAsOf(! empty($settledYears) ? max($settledYears) : now()->year)->first()?->identification_number,
            amount: MoneyFactory::toWholeUnitDecimalString($payment->amount),
            paidOn: ($payment->paid_on ?? $payment->created_at)->format('Y-m-d'),
            concept: $payment->concept ?? "Abono Nro. {$payment->consecutive} del acuerdo de pago predial Nro. {$agreement->consecutive}",
            paymentMethod: $payment->payment_method ?? 'bank',
            debitAccount: $payment->bank_account ?? EntitySetting::current()->bank_account,
            settledAssessments: $this->assessments($agreement, $settledYears),
            agreement: $this->standing($agreement, $payment),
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
     * @return array{total: string, paid_to_date: string, settled_to_date: string, is_final: bool}
     */
    private function standing(Agreement $agreement, AgreementPayment $payment): array
    {
        $payments = $agreement->payments()->whereNull('reversed_at')->where('consecutive', '<=', $payment->consecutive)->get();
        $total = MoneyFactory::ceilToMajorUnit($agreement->total_amount);
        $paid = $payments->reduce(
            fn (Money $sum, AgreementPayment $payment): Money => $sum->add(MoneyFactory::ceilToMajorUnit($payment->amount)),
            MoneyFactory::zero(),
        );
        $settled = collect($this->assessments($agreement, $payments->pluck('settled_years')->flatten()->filter()->all()))
            ->flatMap(fn (array $assessment): array => $assessment['details'])
            ->sum(fn (array $detail): int => (int) $detail['total']);

        return [
            'total' => MoneyFactory::toWholeUnitDecimalString($total),
            'paid_to_date' => MoneyFactory::toWholeUnitDecimalString($paid),
            'settled_to_date' => (string) $settled,
            'is_final' => $paid->greaterThanOrEqual($total),
        ];
    }

    /**
     * @param  array<int, int>  $years
     * @return list<array<string, mixed>>
     */
    private function assessments(Agreement $agreement, array $years): array
    {
        return FinancieroElectronicPaymentVoucher::assessmentsPayload(
            $agreement->assessments()->with('details')->whereIn('fiscal_year', $years)->orderBy('fiscal_year')->get(),
        );
    }
}
