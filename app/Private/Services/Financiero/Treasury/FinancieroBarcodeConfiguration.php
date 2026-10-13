<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Services\Financiero\FinancieroApiClient;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Read-only adapter for the bank barcode configuration (EAN prefix and entity
 * code) that lives in the Financiero system's database, a separate product AMS
 * integrates with.
 */
class FinancieroBarcodeConfiguration
{
    /**
     * @return object{codigo: string, codini: string}|null Null when Financiero is unavailable or has no active configuration.
     */
    public function get(): ?object
    {
        try {
            $configuration = app(FinancieroApiClient::class)->get('/barcode-configuration');
        } catch (Throwable $e) {
            Log::warning('Financiero barcode configuration unavailable: '.$e->getMessage());

            return null;
        }

        if (blank($configuration['codigo'] ?? null) || blank($configuration['codini'] ?? null)) {
            return null;
        }

        return (object) [
            'codigo' => (string) $configuration['codigo'],
            'codini' => (string) $configuration['codini'],
        ];
    }
}
