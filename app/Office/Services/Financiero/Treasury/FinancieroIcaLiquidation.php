<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Services\Financiero\FinancieroApiClient;
use Illuminate\Http\Client\RequestException;

/**
 * Industry and Commerce Tax (ICA) liquidations live in Financiero, which
 * liquidates them and books their cash receipt. AMS only reads the ones a
 * taxpayer can still pay (for eCollect's ERP Agent lookup); the electronic
 * payment of an installment goes back as any other one
 * (`FinancieroElectronicPaymentVoucher`).
 */
class FinancieroIcaLiquidation
{
    public function __construct(protected FinancieroApiClient $client) {}

    /**
     * The open liquidations, each as the next installment due.
     *
     * @return array<int, array{id_industria: int, tercero: string, fiscal_year: string, issued_at: string, installment: int, installments: int, amount: float|int, total: float|int}>
     *
     * @throws RequestException
     */
    public function pending(?string $taxpayerIdentification, ?int $liquidationId = null): array
    {
        $query = array_filter([
            'tercero' => $taxpayerIdentification,
            'id_industria' => $liquidationId,
        ], fn ($value) => $value !== null && $value !== '');

        if ($query === []) {
            return [];
        }

        return $this->client->get('/ica-pending-liquidations', $query)['liquidations'] ?? [];
    }
}
