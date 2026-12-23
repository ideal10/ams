<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Services\Pdf\DocumentIssuer;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/**
 * The Excel of the inventory: the columns of the printed one, with where each
 * file is and until when it is kept.
 */
final class InventorySpreadsheet
{
    /** The row of the headings; the files go below. */
    public const int HEADER_ROW = 4;

    private const array COLUMNS = [
        ['N°', 7], ['Expediente', 13], ['Dependencia', 28], ['Código', 16], ['Serie y subserie', 32], ['Asunto', 45], ['Fecha inicial', 12], ['Fecha final', 12], ['Caja', 9], ['Carpeta', 9],
        ['Folios', 9], ['Soporte', 13], ['Notas', 36], ['Ubicación', 34], ['Estado', 11], ['Etapa', 18], ['En gestión hasta', 13], ['En central hasta', 13], ['Disposición final', 18],
    ];

    /** Positions in COLUMNS. */
    private const array NUMBERS = [0, 10];

    private const array DATES = [6, 7, 16, 17];

    /**
     * @param  list<array<string, mixed>>  $files  rows of ArchiveFileCatalog
     */
    public static function build(array $files, string $subtitle): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Inventario');
        $sheet->setCellValue('A1', 'Inventario documental')->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValueExplicit('A2', DocumentIssuer::current()->name." · {$subtitle} · ".ArchiveClock::now()->format('d/m/Y H:i'), DataType::TYPE_STRING);
        ArchiveSpreadsheet::columns($sheet, self::HEADER_ROW, self::COLUMNS);

        foreach ($files as $index => $file) {
            $row = InventoryRow::of($file);
            $line = self::HEADER_ROW + 1 + $index;

            foreach ([
                $index + 1, $row->number, $file['dependency_name'], $row->code, $row->series, $row->subject, $row->from, $row->to, $row->box, $row->folder, $row->folios, $row->support,
                $row->notes, $file['location'], $file['status_label'], $file['stage_label'], $file['management_until'], $file['central_until'], $file['disposition_label'],
            ] as $column => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                // Text stays text: a box "007" or a subject that starts with "=".
                match (true) {
                    in_array($column, self::NUMBERS, true) => $sheet->setCellValue([$column + 1, $line], $value),
                    in_array($column, self::DATES, true) => $sheet->setCellValue([$column + 1, $line], Date::stringToExcel($value)),
                    default => $sheet->setCellValueExplicit([$column + 1, $line], $value, DataType::TYPE_STRING),
                };
            }
        }

        $last = max(self::HEADER_ROW + 1, self::HEADER_ROW + count($files));
        $body = $sheet->getStyle([1, self::HEADER_ROW + 1, count(self::COLUMNS), $last]);
        $body->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);

        foreach (self::DATES as $column) {
            $sheet->getStyle([$column + 1, self::HEADER_ROW + 1, $column + 1, $last])->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        }

        $sheet->setAutoFilter([1, self::HEADER_ROW, count(self::COLUMNS), $last]);

        return $spreadsheet;
    }
}
