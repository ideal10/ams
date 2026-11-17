<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Services\Financiero\FinancieroApiClient;
use Illuminate\Http\Client\RequestException;

/**
 * Property tax payment agreements still live in Financiero for the tenants
 * that have not moved them to AMS: `tesoacuerdopredial`, its installments and
 * the abonos that cover them. AMS only reads the installment each open
 * agreement has due, for eCollect's ERP Agent lookup (service code `04`); the
 * payment itself is booked as an abono by staff in Financiero.
 */
class FinancieroAgreementInstallment
{
    public function __construct(protected FinancieroApiClient $client) {}

    /**
     * The next installment due on each open agreement, for what the active
     * abonos leave of it. `due_date` is Financiero's raw `fecha_pago`, which
     * legacy agreements may hold as `--`.
     *
     * @return array<int, array{idacuerdo: int, tercero: string, codcatastral: string, installment: int, installments: int, amount: float|int, due_date: string, agreement_total: float|int, paid_to_date: float|int}>
     *
     * @throws RequestException
     */
    public function pending(?string $taxpayerIdentification, ?int $agreementId = null): array
    {
        $query = array_filter([
            'tercero' => $taxpayerIdentification,
            'idacuerdo' => $agreementId,
        ], fn ($value) => $value !== null && $value !== '');

        if ($query === []) {
            return [];
        }

        return $this->client->get('/property-tax-agreement-installments', $query)['installments'] ?? [];
    }
}
