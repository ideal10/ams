<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The heading row of the retention table template, the same one financiero has,
 * and the download of the module's Excel files. Listings are ListingSpreadsheet.
 */
final class ArchiveSpreadsheet
{
    private const string HEADER_FILL = 'D0FAE5';

    private const string HEADER_TEXT = '006045';

    /**
     * Writes the heading row, and freezes it.
     *
     * @param  list<array{0: string, 1: int}>  $columns  label and width
     */
    public static function columns(Worksheet $sheet, int $row, array $columns): void
    {
        foreach ($columns as $index => [$label, $width]) {
            $sheet->setCellValue([$index + 1, $row], $label);
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }

        $sheet->getStyle([1, $row, count($columns), $row])->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => self::HEADER_TEXT]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADER_FILL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(34);
        $sheet->freezePane('A'.($row + 1));
    }

    public static function download(Spreadsheet $spreadsheet, string $name): StreamedResponse
    {
        return response()->streamDownload(
            fn () => IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output'),
            $name,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }
}
