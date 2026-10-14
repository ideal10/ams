<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Services\Financiero\FinancieroApiClient;
use Illuminate\Http\Client\RequestException;

/**
 * Checks cash receipts (recibos de caja) against the Financiero system, where
 * they are issued.
 */
class FinancieroCashReceipt
{
    /**
     * Whether the receipt exists, is a revenue receipt and is not annulled.
     *
     * @throws RequestException when Financiero cannot answer
     */
    public function isValid(string $receiptNumber): bool
    {
        return (bool) (app(FinancieroApiClient::class)->get('/cash-receipt', ['receipt' => $receiptNumber])['valid'] ?? false);
    }
}
