<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Services\Financiero\FinancieroApiClient;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Read-only adapter for the bank accounts a collection can be deposited into,
 * which live in the Financiero system's chart of accounts.
 */
class FinancieroBankAccounts
{
    /**
     * @return array<int, array{account: string, number: string|null, bank_name: string|null, type: string|null}>
     */
    public function all(): array
    {
        try {
            return app(FinancieroApiClient::class)->get('/treasury-bank-accounts')['accounts'] ?? [];
        } catch (Throwable $e) {
            // Financiero API unavailable: the payment form falls back to the tenant's default account.
            Log::warning('Financiero bank accounts unavailable: '.$e->getMessage());

            return [];
        }
    }
}
