<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Services\Spreadsheet\ListingSpreadsheet;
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
        $title = "Plan Anual de Auditoría {$plan['year']}";
        $detail = $plan['status_label'].($plan['approval_record'] === '' ? '' : " · Acta {$plan['approval_record']}");
        $spreadsheet = ListingSpreadsheet::build('Actividades', $title, $detail,
            [['N°', 7, ListingSpreadsheet::NUMBER], ['Tipo', 22], ['Actividad', 50], ['Unidad auditable', 36], ['Responsable', 28], ['Inicio', 12, ListingSpreadsheet::DATE], ['Fin', 12, ListingSpreadsheet::DATE], ['Días de auditor', 12, ListingSpreadsheet::NUMBER], ['Estado', 13, ListingSpreadsheet::CODE], ['Cumplida el', 12, ListingSpreadsheet::DATE], ['Resultado o motivo', 45]],
            array_map(fn (array $activity): array => [
                $activity['number'], $activity['kind_label'], $activity['name'], $activity['unit_name'], $activity['responsible'], $activity['starts_on'], $activity['ends_on'], $activity['auditor_days'],
                $activity['state_label'], $activity['done_on'], implode(' · ', array_filter([$activity['result'], $activity['cancelled_reason'] ?: $activity['change_reason']])),
            ], $plan['activities']));
        ListingSpreadsheet::addSheet($spreadsheet, 'Priorización', $title, $detail,
            [['Código', 9, ListingSpreadsheet::CODE], ['Unidad auditable', 45], ...array_map(fn (array $criterion): array => ["{$criterion['name']} ({$criterion['weight']}%)", 16, ListingSpreadsheet::NUMBER], $plan['criteria']), ['Calificación', 12, ListingSpreadsheet::NUMBER], ['Criticidad', 12, ListingSpreadsheet::CODE], ['Última auditoría', 14, ListingSpreadsheet::DATE], ['Norma', 40]],
            array_map(fn (array $rating): array => [
                $rating['unit'], $rating['name'], ...array_map(fn (array $criterion): ?int => ((array) $rating['scores'])[$criterion['key']] ?? null, $plan['criteria']),
                $rating['criticality'] === null ? null : (float) $rating['criticality'], $rating['level_label'], $rating['last_audited_on'], $rating['legal_basis'],
            ], $plan['ratings']));

        return $spreadsheet;
    }
}
