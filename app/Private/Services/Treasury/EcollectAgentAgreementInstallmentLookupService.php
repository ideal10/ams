<?php

namespace App\Private\Services\Treasury;

use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Services\Financiero\Treasury\FinancieroAgreementInstallment;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Support\Collection;
use Money\Money;

/**
 * Resolves the Financiero property tax agreement installments a taxpayer can
 * still pay, for eCollect's ERP Agent methods (service code `04`). The
 * counterpart of `EcollectAgentIcaLookupService`, except that AMS does not
 * model these documents: each match is Financiero's installment as reported.
 * Reference1 is the taxpayer's identification number, Reference2 the
 * Financiero agreement number and Reference3 the installment, echoed back by
 * `NotifyPayments` like the rest of the ReferenceArray.
 *
 * AMS only records these payments, and Financiero keeps reporting the
 * installment as due until staff book the abono, so an installment an
 * accepted electronic payment already settled is left out.
 */
class EcollectAgentAgreementInstallmentLookupService
{
    public const EXTERNAL_REFERENCE_PREFIX = 'financiero-agreement:';

    public function __construct(protected FinancieroAgreementInstallment $installments) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function resolve(?string $reference1, ?string $reference2, ?string $reference3 = null): Collection
    {
        if (filled($reference2) && ! ctype_digit($reference2)) {
            return collect();
        }

        $matches = collect($this->installments->pending($reference1, filled($reference2) ? (int) $reference2 : null))
            ->when(filled($reference3), fn (Collection $installments) => $installments->where('installment', (int) $reference3))
            ->values();

        $settled = ElectronicPayment::query()
            ->whereIn('external_reference', $matches->map(fn (array $installment) => self::externalReference($installment)))
            ->where('status', TransactionStatus::SUCCEEDED)
            ->pluck('external_reference');

        return $matches
            ->reject(fn (array $installment) => $settled->contains(self::externalReference($installment)))
            ->values();
    }

    /**
     * What is due on the installment. Financiero reports it as a JSON number,
     * so it is fixed to two decimals before it is parsed.
     *
     * @param  array{amount: float|int|string}  $installment
     */
    public static function amount(array $installment): Money
    {
        return MoneyFactory::fromDecimalString(number_format((float) $installment['amount'], 2, '.', ''));
    }

    /**
     * Names the installment an electronic payment settles, e.g.
     * `financiero-agreement:42:installment:3`.
     *
     * @param  array{idacuerdo: int|string, installment: int|string}  $installment
     */
    public static function externalReference(array $installment): string
    {
        return self::EXTERNAL_REFERENCE_PREFIX.(int) $installment['idacuerdo'].':installment:'.(int) $installment['installment'];
    }
}
