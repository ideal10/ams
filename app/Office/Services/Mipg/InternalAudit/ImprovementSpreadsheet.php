<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Services\Spreadsheet\ListingSpreadsheet;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * The Excel of the improvement plans: a row for each action, with what the
 * technical annex of the guide of Función Pública asks to consolidate.
 */
final class ImprovementSpreadsheet
{
    /**
     * @param  list<array<string, mixed>>  $plans  ImprovementPlanCatalog::detail()
     */
    public static function build(array $plans): Spreadsheet
    {
        $rows = [];

        foreach ($plans as $plan) {
            foreach ($plan['actions'] as $action) {
                $rows[] = [
                    $plan['number'], $plan['unit_name'], $plan['source_label'], $plan['source_reference'], $plan['status_label'], $action['number'], $action['finding_code'], $action['finding_description'], $action['risk'], $action['cause'],
                    $action['kind_label'], $action['action'], $action['goal'], $action['indicator'], $action['responsible_name'], $action['starts_on'], $action['ends_on'], $action['percent'], $action['status_label'],
                    $action['done_on'], $action['effectiveness'], $action['verification'],
                ];
            }
        }

        return ListingSpreadsheet::build('Acciones', 'Planes de mejoramiento', '', [
            ['Plan', 14, ListingSpreadsheet::CODE], ['Proceso o unidad', 28], ['Fuente', 20], ['Informe', 22], ['Estado del plan', 14, ListingSpreadsheet::CODE], ['Acción N°', 9, ListingSpreadsheet::NUMBER], ['Código del hallazgo', 12, ListingSpreadsheet::CODE], ['Hallazgo', 45], ['Riesgo', 30], ['Causa raíz', 40],
            ['Tipo', 12], ['Acción', 45], ['Meta', 30], ['Indicador', 30], ['Responsable', 28], ['Inicio', 12, ListingSpreadsheet::DATE], ['Fin', 12, ListingSpreadsheet::DATE], ['Avance %', 10, ListingSpreadsheet::NUMBER], ['Estado', 20, ListingSpreadsheet::CODE], ['Cumplida el', 12, ListingSpreadsheet::DATE], ['Efectividad %', 12, ListingSpreadsheet::NUMBER], ['Verificación', 45],
        ], $rows);
    }
}
