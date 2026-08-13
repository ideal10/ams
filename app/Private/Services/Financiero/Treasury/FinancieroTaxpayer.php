<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Services\Financiero\FinancieroApiClient;
use Throwable;

/**
 * Read-only adapter for taxpayers (financiero's `terceros` table). AMS has
 * no local `Taxpayer` model — declarations reference a taxpayer by
 * identification number only, and resolve display data live over the
 * financiero bridge.
 */
class FinancieroTaxpayer
{
    /**
     * Typeahead search by identification number or name.
     *
     * @return list<array{identification_number: string, document_type: string, name: string, address: string|null, phone: string|null, mobile_phone: string|null, email: string|null, department_code: string|null, municipality_code: string|null, tax_regime: string|null, is_taxpayer: bool, is_active: bool}>
     */
    public function search(string $query): array
    {
        try {
            return app(FinancieroApiClient::class)->get('/terceros-search', ['q' => $query]);
        } catch (Throwable) {
            // Financiero API unavailable: the taxpayer picker shows no results.
            return [];
        }
    }

    /**
     * @return array{identification_number: string, document_type: string, name: string, address: string|null, phone: string|null, mobile_phone: string|null, email: string|null, department_code: string|null, municipality_code: string|null, tax_regime: string|null, is_taxpayer: bool, is_active: bool}|null
     */
    public function find(string $identificationNumber): ?array
    {
        try {
            $tercero = app(FinancieroApiClient::class)->get('/terceros', ['cedulanit' => $identificationNumber]);

            return $tercero !== [] ? $tercero : null;
        } catch (Throwable) {
            // Financiero API unavailable: the declaration screen renders without a taxpayer name.
            return null;
        }
    }
}
