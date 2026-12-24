<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Services\Spreadsheet\ListingSpreadsheet;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * The Excel of the inventory: the columns of the printed one, with where each
 * file is and until when it is kept.
 */
final class InventorySpreadsheet
{
    private const array COLUMNS = [
        ['N°', 7, ListingSpreadsheet::NUMBER], ['Expediente', 13, ListingSpreadsheet::CODE], ['Dependencia', 28], ['Código', 16, ListingSpreadsheet::CODE], ['Serie y subserie', 32], ['Asunto', 45], ['Fecha inicial', 12, ListingSpreadsheet::DATE], ['Fecha final', 12, ListingSpreadsheet::DATE], ['Caja', 9, ListingSpreadsheet::CODE], ['Carpeta', 9, ListingSpreadsheet::CODE],
        ['Folios', 9, ListingSpreadsheet::NUMBER], ['Soporte', 13, ListingSpreadsheet::CODE], ['Notas', 36], ['Ubicación', 34], ['Estado', 11, ListingSpreadsheet::CODE], ['Etapa', 18, ListingSpreadsheet::CODE], ['En gestión hasta', 13, ListingSpreadsheet::DATE], ['En central hasta', 13, ListingSpreadsheet::DATE], ['Disposición final', 18],
    ];

    /**
     * @param  list<array<string, mixed>>  $files  rows of ArchiveFileCatalog
     */
    public static function build(array $files, string $subtitle): Spreadsheet
    {
        $rows = [];

        foreach ($files as $index => $file) {
            $row = InventoryRow::of($file);
            $rows[] = [
                $index + 1, $row->number, $file['dependency_name'], $row->code, $row->series, $row->subject, $row->from, $row->to, $row->box, $row->folder, $row->folios, $row->support,
                $row->notes, $file['location'], $file['status_label'], $file['stage_label'], $file['management_until'], $file['central_until'], $file['disposition_label'],
            ];
        }

        return ListingSpreadsheet::build('Inventario', 'Inventario documental', $subtitle, self::COLUMNS, $rows);
    }
}
