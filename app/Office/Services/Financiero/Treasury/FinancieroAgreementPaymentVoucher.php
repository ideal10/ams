<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\Client\RequestException;

/**
 * Books an agreement payment ("abono") in Financiero, which remains the system
 * of record for treasury accounting. Mirrors the v0.1 two-stage model: each
 * abono moves money into the bridge account, and every fiscal year the abono
 * brings to fully covered gets its own predial cash receipt against it.
 *
 * Both calls are idempotent on the payment consecutive, so queue retries are safe.
 */
class FinancieroAgreementPaymentVoucher
{
    /**
     * @param  string  $userDocument  the identification number of the staff user behind it, whose period Financiero checks
     * @return array{id_recibos?: array<int, int>, already_processed?: bool}
     *
     * @throws RequestException
     */
    public function post(AgreementPayment $payment, ?string $userDocument = null): array
    {
        return app(FinancieroApiClient::class)->post('/agreement-payment-voucher', [
            ...$this->buildPayload($payment),
            ...FinancieroApiClient::mainLineFields(['user_document' => $userDocument]),
        ]);
    }

    /**
     * @param  string  $userDocument  as in `post()`
     * @return array{ok?: bool, nothing_to_reverse?: bool}
     *
     * @throws RequestException
     */
    public function reverse(AgreementPayment $payment, ?string $userDocument = null): array
    {
        return app(FinancieroApiClient::class)->post('/agreement-payment-voucher-reversal', [
            'payment_consecutive' => $payment->consecutive,
            ...FinancieroApiClient::mainLineFields(['user_document' => $userDocument]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(AgreementPayment $payment): array
    {
        $agreement = $payment->agreement;
        $property = $agreement->property;
        $settledYears = $payment->settled_years ?? [];

        $settledAssessments = $agreement->assessments()
            ->with('details')
            ->whereIn('fiscal_year', $settledYears)
            ->orderBy('fiscal_year')
            ->get();

        return [
            'payment_consecutive' => $payment->consecutive,
            'agreement_consecutive' => $agreement->consecutive,
            'cadastral_code' => $property?->cadastral_code,
            'payer_identification' => $property?->owners()->mainAsOf(! empty($settledYears) ? max($settledYears) : now()->year)->first()?->identification_number,
            'amount' => MoneyFactory::toWholeUnitDecimalString($payment->amount),
            'paid_on' => ($payment->paid_on ?? $payment->created_at)->format('Y-m-d'),
            'concept' => $payment->concept ?? "Abono Nro. {$payment->consecutive} del acuerdo de pago predial Nro. {$agreement->consecutive}",
            'payment_method' => $payment->payment_method ?? 'bank',
            'debit_account' => $payment->bank_account ?? EntitySetting::current()->bank_account,
            'settled_assessments' => FinancieroElectronicPaymentVoucher::assessmentsPayload($settledAssessments),
        ];
    }
}
