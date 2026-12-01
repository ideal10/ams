<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Services\Financiero\FinancieroApiClient;
use Illuminate\Http\Client\RequestException;

/**
 * Other collections (`otros recaudos`) still live in Financiero:
 * `tesorecaudos` and its detail. AMS only reads the ones that are pending,
 * for eCollect's ERP Agent lookup (service code `03`); the payment itself is
 * booked as a cash receipt by staff in Financiero.
 */
class FinancieroOtherCollection
{
    public function __construct(protected FinancieroApiClient $client) {}

    /**
     * The pending collections of a taxpayer, or the one a collection number
     * names. `date` is Financiero's `fecha` as `Y-m-d`.
     *
     * @return array<int, array{id_recaudo: int, tercero: string, date: string, year: int, concept: string, total: float|int}>
     *
     * @throws RequestException
     */
    public function pending(?string $taxpayerIdentification, ?int $collectionId = null): array
    {
        $query = array_filter([
            'tercero' => $taxpayerIdentification,
            'id_recaudo' => $collectionId,
        ], fn ($value) => $value !== null && $value !== '');

        if ($query === []) {
            return [];
        }

        return $this->client->get('/other-collections-pending', $query)['collections'] ?? [];
    }
}
