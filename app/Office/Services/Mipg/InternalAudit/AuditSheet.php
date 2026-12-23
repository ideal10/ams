<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Services\Mipg\DocumentManagement\ArchiveSpreadsheet;
use App\Services\Pdf\DocumentIssuer;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * A sheet of the module: its title, the entity and a table.
 */
final class AuditSheet
{
    /** The row of the headings; the rows go below. */
    public const int HEADER_ROW = 4;

    /**
     * @param  list<array{0: string, 1: int}>  $columns  title and width
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<int>  $dates  positions of the columns with dates
     */
    public static function fill(Worksheet $sheet, string $title, string $detail, array $columns, array $rows, array $dates): void
    {
        $sheet->setCellValueExplicit('A1', $title, DataType::TYPE_STRING)->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValueExplicit('A2', implode(' · ', array_filter([DocumentIssuer::current()->name, $detail])), DataType::TYPE_STRING);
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

    public static function day(?string $day): int|float|null
    {
        return $day === null ? null : (Date::stringToExcel($day) ?: null);
    }
}
