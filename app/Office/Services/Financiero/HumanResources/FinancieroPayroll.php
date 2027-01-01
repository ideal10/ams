<?php

namespace App\Office\Services\Financiero\HumanResources;

use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\FinancieroApiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * What the payroll sheets need to know of Financiero, where the payroll is
 * made. An old Financiero cannot say: then each method returns null, and the
 * caller keeps to what it did before.
 */
class FinancieroPayroll
{
    public function __construct(private FinancieroApiClient $client) {}

    /**
     * The fiscal years that are open.
     *
     * @return list<int>|null
     *
     * @throws BridgeException|RequestException|ConnectionException when it does not answer
     */
    public function openYears(): ?array
    {
        if (! FinancieroBridgeState::current()->supports('open_years')) {
            return null;
        }

        return array_map(intval(...), $this->read('/open-years', [], 'years', is_array(...)));
    }

    /**
     * Whether a payroll of the month is already approved. Financiero does not
     * know which sheet was used for it.
     *
     * @throws BridgeException|RequestException|ConnectionException when it does not answer
     */
    public function isMonthApproved(int $fiscalYear, int $month): ?bool
    {
        if (! FinancieroBridgeState::current()->supports('payroll_approvals')) {
            return null;
        }

        return $this->read('/payroll-approvals', ['fiscal_year' => $fiscalYear, 'month' => $month], 'approved', is_bool(...));
    }

    /**
     * @param  array<string, int>  $query
     * @param  callable(mixed): bool  $isValid  whether the field says what it should
     */
    private function read(string $path, array $query, string $field, callable $isValid): mixed
    {
        $value = $this->client->get($path, $query)[$field] ?? null;

        return $isValid($value) ? $value : throw BridgeException::refused('temporary.unreadable', 'Financiero respondió algo que AMS no puede leer.');
    }
}
