<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\Client\RequestException;

/**
 * Books a forgiveness (prescripción, legacy voucher type 18) in Financiero, which
 * remains the system of record for treasury accounting: one line per forgiven
 * fiscal year and concept, from the assessments the forgiveness is linked to.
 *
 * Both calls are idempotent on the forgiveness consecutive, so queue retries are safe.
 */
class FinancieroForgivenessVoucher
{
    /**
     * @param  string  $userDocument  the identification number of the staff user behind it, whose period Financiero checks
     * @return array{numerotipo?: int, already_processed?: bool}
     *
     * @throws RequestException
     */
    public function post(Forgiveness $forgiveness, ?string $userDocument = null): array
    {
        $property = $forgiveness->property;
        $amount = $forgiveness->amount ?? MoneyFactory::zero();

        return app(FinancieroApiClient::class)->post('/forgiveness-vouchers', [
            'forgiveness_consecutive' => $forgiveness->consecutive,
            ...FinancieroApiClient::mainLineFields(['user_document' => $userDocument]),
            'cadastral_code' => $property?->cadastral_code,
            'owner_identification' => $property?->owners()->mainAsOf(! empty($forgiveness->years) ? max($forgiveness->years) : now()->year)->first()?->identification_number,
            'date' => $forgiveness->created_at->format('Y-m-d'),
            'amount' => MoneyFactory::toWholeUnitDecimalString($amount),
            'assessments' => FinancieroElectronicPaymentVoucher::reconcileDetailTotals(
                FinancieroElectronicPaymentVoucher::assessmentsPayload(
                    $forgiveness->assessments()->with('details')->orderBy('fiscal_year')->get(),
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
    public function reverse(Forgiveness $forgiveness, ?string $userDocument = null): array
    {
        return app(FinancieroApiClient::class)->post('/forgiveness-voucher-reversal', [
            'forgiveness_consecutive' => $forgiveness->consecutive,
            ...FinancieroApiClient::mainLineFields(['user_document' => $userDocument]),
        ]);
    }
}
