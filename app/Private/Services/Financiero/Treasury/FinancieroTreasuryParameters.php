<?php

namespace App\Private\Services\Financiero\Treasury;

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
            $db = tenant()->legacyDatabase();

            $configBasica = $db->table('configbasica')
                ->where('estado', 'S')
                ->first(['art_predial', 'art_notificacion']);

            $tesoParametros = $db->table('tesoparametros')
                ->where('estado', 'S')
                ->first(['nombreteso']);

            tenant()->legacyDatabaseClose();

            $parameters['art_predial'] = $configBasica->art_predial ?? null;
            $parameters['art_notificacion'] = $configBasica->art_notificacion ?? null;
            $parameters['treasurer_name'] = $tesoParametros->nombreteso ?? null;
        } catch (Throwable) {
            // Financiero database unavailable: documents render without the article references.
        }

        return $parameters;
    }
}
