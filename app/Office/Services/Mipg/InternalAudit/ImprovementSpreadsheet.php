<?php

namespace App\Office\Services\Mipg\InternalAudit;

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
        $spreadsheet = new Spreadsheet;
        $rows = [];

        foreach ($plans as $plan) {
            foreach ($plan['actions'] as $action) {
                $rows[] = [
                    $plan['number'], $plan['unit_name'], $plan['source_label'], $plan['source_reference'], $plan['status_label'], $action['number'], $action['finding_code'], $action['finding_description'], $action['risk'], $action['cause'],
                    $action['kind_label'], $action['action'], $action['goal'], $action['indicator'], $action['responsible_name'], AuditSheet::day($action['starts_on']), AuditSheet::day($action['ends_on']), $action['percent'], $action['status_label'],
                    AuditSheet::day($action['done_on']), $action['effectiveness'], $action['verification'],
                ];
            }
        }

        AuditSheet::fill($spreadsheet->getActiveSheet()->setTitle('Acciones'), 'Planes de mejoramiento', '', [
            ['Plan', 14], ['Proceso o unidad', 28], ['Fuente', 20], ['Informe', 22], ['Estado del plan', 14], ['Acción N°', 9], ['Código del hallazgo', 12], ['Hallazgo', 45], ['Riesgo', 30], ['Causa raíz', 40],
            ['Tipo', 12], ['Acción', 45], ['Meta', 30], ['Indicador', 30], ['Responsable', 28], ['Inicio', 12], ['Fin', 12], ['Avance %', 10], ['Estado', 20], ['Cumplida el', 12], ['Efectividad %', 12], ['Verificación', 45],
        ], $rows, [15, 16, 19]);

        return $spreadsheet;
    }
}
