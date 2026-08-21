<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Services\Financiero\FinancieroApiClient;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Read-only adapter for treasury parameters that live in the Financiero
 * system's database (a separate product AMS integrates with): statute
 * article references used by legal documents, the treasurer identification
 * for signature blocks, the clearance certificate signer, and the
 * municipal ICA minimum wage floor (`tesoparametros.tmindustria`).
 */
class FinancieroTreasuryParameters
{
    /**
     * @return array{art_predial: string|null, art_notificacion: string|null, treasurer_name: string|null, clearance_certificate_signer_name: string|null, clearance_certificate_signer_title: string|null, ica_minimum_wage_floor: float|null}
     */
    public function get(): array
    {
        $parameters = [
            'art_predial' => null,
            'art_notificacion' => null,
            'treasurer_name' => null,
            'clearance_certificate_signer_name' => null,
            'clearance_certificate_signer_title' => null,
            'ica_minimum_wage_floor' => null,
        ];

        try {
            $parameters = array_merge($parameters, app(FinancieroApiClient::class)->get('/treasury-parameters'));
        } catch (Throwable $e) {
            // Financiero API unavailable: documents render without the article references.
            Log::warning('Financiero treasury parameters unavailable: '.$e->getMessage());
        }

        $parameters['ica_minimum_wage_floor'] = $parameters['ica_minimum_wage_floor'] === null ? null : (float) $parameters['ica_minimum_wage_floor'];

        return $parameters;
    }
}
