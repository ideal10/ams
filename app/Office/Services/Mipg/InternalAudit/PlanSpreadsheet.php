<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Services\Mipg\DocumentManagement\ArchiveSpreadsheet;
use App\Services\Pdf\DocumentIssuer;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The Excel of the annual plan: its activities and how the units were prioritized.
 */
final class PlanSpreadsheet
{
    /** The row of the headings; the rows go below. */
    public const int HEADER_ROW = 4;

    /**
     * @param  array<string, mixed>  $plan  AuditPlanCatalog::detail()
     */
    public static function build(array $plan): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        self::sheet($spreadsheet->getActiveSheet()->setTitle('Actividades'), $plan,
            [['N°', 7], ['Tipo', 22], ['Actividad', 50], ['Unidad auditable', 36], ['Responsable', 28], ['Inicio', 12], ['Fin', 12], ['Días de auditor', 12], ['Estado', 13], ['Cumplida el', 12], ['Resultado o motivo', 45]],
            array_map(fn (array $activity): array => [
                $activity['number'], $activity['kind_label'], $activity['name'], $activity['unit_name'], $activity['responsible'], self::day($activity['starts_on']), self::day($activity['ends_on']), $activity['auditor_days'],
                $activity['state_label'], self::day($activity['done_on']), implode(' · ', array_filter([$activity['result'], $activity['cancelled_reason'] ?: $activity['change_reason']])),
            ], $plan['activities']), [5, 6, 9]);
        self::sheet($spreadsheet->createSheet()->setTitle('Priorización'), $plan,
            [['Código', 9], ['Unidad auditable', 45], ...array_map(fn (array $criterion): array => ["{$criterion['name']} ({$criterion['weight']}%)", 16], $plan['criteria']), ['Calificación', 12], ['Criticidad', 12], ['Última auditoría', 14], ['Norma', 40]],
            array_map(fn (array $rating): array => [
                $rating['unit'], $rating['name'], ...array_map(fn (array $criterion): ?int => ((array) $rating['scores'])[$criterion['key']] ?? null, $plan['criteria']),
                $rating['criticality'] === null ? null : (float) $rating['criticality'], $rating['level_label'], self::day($rating['last_audited_on']), $rating['legal_basis'],
            ], $plan['ratings']), [count($plan['criteria']) + 4]);
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  list<array{0: string, 1: int}>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<int>  $dates  positions of the columns with dates
     */
    private static function sheet(Worksheet $sheet, array $plan, array $columns, array $rows, array $dates): void
    {
        $sheet->setCellValue('A1', "Plan Anual de Auditoría {$plan['year']}")->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValueExplicit('A2', DocumentIssuer::current()->name." · {$plan['status_label']}".($plan['approval_record'] === '' ? '' : " · Acta {$plan['approval_record']}"), DataType::TYPE_STRING);
        ArchiveSpreadsheet::columns($sheet, self::HEADER_ROW, $columns);

        foreach ($rows as $index => $row) {
            foreach ($row as $column => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                // Text stays text, also when it starts with "=".
                is_string($value) ? $sheet->setCellValueExplicit([$column + 1, self::HEADER_ROW + 1 + $index], $value, DataType::TYPE_STRING) : $sheet->setCellValue([$column + 1, self::HEADER_ROW + 1 + $index], $value);
            }
        }

        foreach ($dates as $column) {
            $sheet->getStyle([$column + 1, self::HEADER_ROW + 1, $column + 1, self::HEADER_ROW + max(1, count($rows))])->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        }
    }

    private static function day(?string $day): int|float|null
    {
        return $day === null ? null : (Date::stringToExcel($day) ?: null);
    }
}
