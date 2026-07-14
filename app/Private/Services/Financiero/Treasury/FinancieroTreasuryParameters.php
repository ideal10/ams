<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Services\Financiero\FinancieroApiClient;
use Throwable;

/**
 * Read-only adapter for treasury parameters that live in the Financiero
 * system's database (a separate product AMS integrates with): statute
 * article references used by legal documents and the treasurer
 * identification for signature blocks.
 */
class FinancieroTreasuryParameters
{
    /**
     * @return array{art_predial: string|null, art_notificacion: string|null, treasurer_name: string|null}
     */
    public function get(): array
    {
        $parameters = [
            'art_predial' => null,
            'art_notificacion' => null,
            'treasurer_name' => null,
        ];

        try {
            $parameters = array_merge($parameters, app(FinancieroApiClient::class)->get('/treasury-parameters'));
        } catch (Throwable) {
            // Financiero API unavailable: documents render without the article references.
        }

        return $parameters;
    }
}
