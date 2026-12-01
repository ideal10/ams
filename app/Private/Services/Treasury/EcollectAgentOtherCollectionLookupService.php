<?php

namespace App\Private\Services\Treasury;

use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Services\Financiero\Treasury\FinancieroOtherCollection;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Support\Collection;
use Money\Money;

/**
 * Resolves the Financiero other collections (`otros recaudos`) a taxpayer can
 * still pay, for eCollect's ERP Agent methods (service code `03`). Like
 * `EcollectAgentAgreementInstallmentLookupService`, AMS does not model these
 * documents: each match is Financiero's collection as reported. Reference1 is
 * the taxpayer's identification number and Reference2 the Financiero
 * collection number.
 *
 * AMS only records these payments, and Financiero keeps reporting the
 * collection as pending until staff book the cash receipt, so a collection an
 * accepted electronic payment already settled is left out.
 */
class EcollectAgentOtherCollectionLookupService
{
    public const EXTERNAL_REFERENCE_PREFIX = 'financiero-other-collection:';

    public function __construct(protected FinancieroOtherCollection $collections) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function resolve(?string $reference1, ?string $reference2): Collection
    {
        if (filled($reference2) && ! ctype_digit($reference2)) {
            return collect();
        }

        $matches = collect($this->collections->pending($reference1, filled($reference2) ? (int) $reference2 : null))->values();

        $settled = ElectronicPayment::query()
            ->whereIn('external_reference', $matches->map(fn (array $collection) => self::externalReference($collection)))
            ->where('status', TransactionStatus::SUCCEEDED)
            ->pluck('external_reference');

        return $matches
            ->reject(fn (array $collection) => $settled->contains(self::externalReference($collection)))
            ->values();
    }

    /**
     * What is due on the collection. Financiero reports it as a JSON number,
     * so it is fixed to two decimals before it is parsed.
     *
     * @param  array{total: float|int|string}  $collection
     */
    public static function amount(array $collection): Money
    {
        return MoneyFactory::fromDecimalString(number_format((float) $collection['total'], 2, '.', ''));
    }

    /**
     * Names the collection an electronic payment settles, e.g.
     * `financiero-other-collection:42`.
     *
     * @param  array{id_recaudo: int|string}  $collection
     */
    public static function externalReference(array $collection): string
    {
        return self::EXTERNAL_REFERENCE_PREFIX.(int) $collection['id_recaudo'];
    }
}
