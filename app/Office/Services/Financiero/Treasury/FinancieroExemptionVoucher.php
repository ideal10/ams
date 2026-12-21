<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\Client\RequestException;

/**
 * Books an exoneración (legacy voucher type 32) or an exento (type 33) in
 * Financiero, which remains the system of record for treasury accounting: one
 * line per exempted fiscal year and concept, from the assessments the exemption
 * is linked to.
 *
 * Both calls are idempotent on the exemption's kind and consecutive, so queue retries are safe.
 */
class FinancieroExemptionVoucher
{
    /**
     * @param  string  $userDocument  the identification number of the staff user behind it, whose period Financiero checks
     * @return array{numerotipo?: int, already_processed?: bool}
     *
     * @throws RequestException
     */
    public function post(Exemption $exemption, ?string $userDocument = null): array
    {
        $property = $exemption->property;
        $amount = $exemption->amount ?? MoneyFactory::zero();

        return app(FinancieroApiClient::class)->post('/exemption-vouchers', [
            'kind' => $exemption->kind->value,
            'voucher_type' => $exemption->kind->voucherType(),
            'exemption_consecutive' => $exemption->consecutive,
            ...FinancieroApiClient::mainLineFields(['user_document' => $userDocument]),
            'cadastral_code' => $property?->cadastral_code,
            'owner_identification' => $property?->owners()->mainAsOf(! empty($exemption->years) ? max($exemption->years) : now()->year)->first()?->identification_number,
            'date' => $exemption->created_at->format('Y-m-d'),
            'amount' => MoneyFactory::toWholeUnitDecimalString($amount),
            'assessments' => FinancieroElectronicPaymentVoucher::reconcileDetailTotals(
                FinancieroElectronicPaymentVoucher::assessmentsPayload(
                    $exemption->assessments()->with('details')->orderBy('fiscal_year')->get(),
                ),
                MoneyFactory::ceilToMajorUnit($amount),
            ),
        ]);
    }

    /**
     * @param  string  $userDocument  as in `post()`
     * @return array{ok?: bool, nothing_to_reverse?: bool, already_reversed?: bool}
     *
     * @throws RequestException
     */
    public function reverse(Exemption $exemption, ?string $userDocument = null): array
    {
        return app(FinancieroApiClient::class)->post('/exemption-voucher-reversal', [
            'kind' => $exemption->kind->value,
            'exemption_consecutive' => $exemption->consecutive,
            ...FinancieroApiClient::mainLineFields(['user_document' => $userDocument]),
        ]);
    }
}
