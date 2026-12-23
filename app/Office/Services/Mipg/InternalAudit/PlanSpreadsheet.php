<?php

namespace App\Office\Services\Mipg\InternalAudit;

use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * The Excel of the annual plan: its activities and how the units were prioritized.
 */
final class PlanSpreadsheet
{
    /**
     * @param  array<string, mixed>  $plan  AuditPlanCatalog::detail()
     */
    public static function build(array $plan): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $title = "Plan Anual de Auditoría {$plan['year']}";
        $detail = $plan['status_label'].($plan['approval_record'] === '' ? '' : " · Acta {$plan['approval_record']}");
        AuditSheet::fill($spreadsheet->getActiveSheet()->setTitle('Actividades'), $title, $detail,
            [['N°', 7], ['Tipo', 22], ['Actividad', 50], ['Unidad auditable', 36], ['Responsable', 28], ['Inicio', 12], ['Fin', 12], ['Días de auditor', 12], ['Estado', 13], ['Cumplida el', 12], ['Resultado o motivo', 45]],
            array_map(fn (array $activity): array => [
                $activity['number'], $activity['kind_label'], $activity['name'], $activity['unit_name'], $activity['responsible'], AuditSheet::day($activity['starts_on']), AuditSheet::day($activity['ends_on']), $activity['auditor_days'],
                $activity['state_label'], AuditSheet::day($activity['done_on']), implode(' · ', array_filter([$activity['result'], $activity['cancelled_reason'] ?: $activity['change_reason']])),
            ], $plan['activities']), [5, 6, 9]);
        AuditSheet::fill($spreadsheet->createSheet()->setTitle('Priorización'), $title, $detail,
            [['Código', 9], ['Unidad auditable', 45], ...array_map(fn (array $criterion): array => ["{$criterion['name']} ({$criterion['weight']}%)", 16], $plan['criteria']), ['Calificación', 12], ['Criticidad', 12], ['Última auditoría', 14], ['Norma', 40]],
            array_map(fn (array $rating): array => [
                $rating['unit'], $rating['name'], ...array_map(fn (array $criterion): ?int => ((array) $rating['scores'])[$criterion['key']] ?? null, $plan['criteria']),
                $rating['criticality'] === null ? null : (float) $rating['criticality'], $rating['level_label'], AuditSheet::day($rating['last_audited_on']), $rating['legal_basis'],
            ], $plan['ratings']), [count($plan['criteria']) + 4]);
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }
}
