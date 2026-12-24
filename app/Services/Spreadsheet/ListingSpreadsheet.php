<?php

namespace App\Services\Spreadsheet;

use App\Office\Helpers\Treasury\TreasuryLogoHelper;
use App\Services\Pdf\DocumentIssuer;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The Excel of a listing, with the look of financiero's
 * App\Spreadsheet\ListingSpreadsheet: the entity with its logo, the title and
 * the filters on top; the headings on the pastel fill, frozen and filterable;
 * one striped row per record. It prints landscape, one page wide.
 *
 * Text is always written as text, also when it starts with "=" or a zero.
 */
final class ListingSpreadsheet
{
    /** Left-aligned text, wrapped. */
    public const string TEXT = 'text';

    /** Centered text: codes, document numbers, states. */
    public const string CODE = 'code';

    /** A number, centered. */
    public const string NUMBER = 'number';

    /** A Y-m-d date, written as an Excel date. */
    public const string DATE = 'date';

    /** The row of the headings; the records go below. */
    public const int HEADER_ROW = 6;

    // The palette of financiero's App\Pdf\Palette.
    private const string HEADER_FILL = 'D0FAE5';

    private const string HEADER_TEXT = '006045';

    private const string STRIPE = 'F0FDF4';

    private const string PRIMARY = '00BC7D';

    private const string BORDER = 'E2E8F0';

    private const string TEXT_COLOR = '1E293B';

    private const string MUTED = '64748B';

    /**
     * A book with one listing.
     *
     * @param  list<array{0: string, 1: int, 2?: string}>  $columns  title, width and type
     * @param  list<list<string|int|float|null>>  $rows
     */
    public static function build(string $sheetName, string $title, string $filters, array $columns, array $rows): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator('IDEAL 10')->setTitle($title);
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10)->getColor()->setRGB(self::TEXT_COLOR);
        self::fill($spreadsheet->getActiveSheet(), $sheetName, $title, $filters, $columns, $rows);

        return $spreadsheet;
    }

    /**
     * Another listing in the same book.
     *
     * @param  list<array{0: string, 1: int, 2?: string}>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     */
    public static function addSheet(Spreadsheet $spreadsheet, string $sheetName, string $title, string $filters, array $columns, array $rows): void
    {
        self::fill($spreadsheet->createSheet(), $sheetName, $title, $filters, $columns, $rows);
        $spreadsheet->setActiveSheetIndex(0);
    }

    /**
     * @param  list<array{0: string, 1: int, 2?: string}>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     */
    private static function fill(Worksheet $sheet, string $sheetName, string $title, string $filters, array $columns, array $rows): void
    {
        $sheet->setTitle($sheetName)->setShowGridlines(false);
        $issuer = DocumentIssuer::current();
        $last = Coordinate::stringFromColumnIndex(count($columns));
        self::heading($sheet, $issuer, $title, $filters, $last);
        self::columns($sheet, $columns, $last);
        self::body($sheet, $columns, $rows, $last);

        $sheet->freezePane('A'.(self::HEADER_ROW + 1));
        $sheet->setSelectedCell('A'.(self::HEADER_ROW + 1));
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_LETTER)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(self::HEADER_ROW, self::HEADER_ROW)->setHorizontalCentered(true);
        $sheet->getPageMargins()->setTop(0.5)->setBottom(0.6)->setLeft(0.4)->setRight(0.4);
        $sheet->getHeaderFooter()->setOddFooter('&L&8'.str_replace('&', '&&', $issuer->name).'&R&8Página &P de &N');
    }

    private static function heading(Worksheet $sheet, DocumentIssuer $issuer, string $title, string $filters, string $last): void
    {
        $generated = 'Generado el '.Carbon::now('America/Bogota')->format('d/m/Y H:i');
        $lines = [
            1 => [$issuer->name, 14, true, self::HEADER_TEXT],
            2 => ['NIT '.$issuer->taxId, 10, false, self::MUTED],
            3 => [mb_strtoupper($title), 12, true, self::PRIMARY],
            4 => [implode('   ·   ', array_filter([$filters, $generated])), 9, false, self::MUTED],
        ];

        foreach ($lines as $row => [$text, $size, $bold, $color]) {
            $sheet->mergeCells("B{$row}:{$last}{$row}");
            $sheet->setCellValueExplicit("B{$row}", $text, DataType::TYPE_STRING);
            $style = $sheet->getStyle("B{$row}");
            $style->getFont()->setSize($size)->setBold($bold)->setItalic($row === 4)->getColor()->setRGB($color);
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getRowDimension($row)->setRowHeight($row === 1 ? 22 : 17);
        }

        $sheet->getStyle("A4:{$last}4")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB(self::PRIMARY);
        $path = TreasuryLogoHelper::pathForTenant();

        if ($path !== null) {
            $logo = new Drawing;
            $logo->setName('Logo')->setPath($path)->setHeight(64)->setCoordinates('A1')->setOffsetX(6)->setOffsetY(4)->setWorksheet($sheet);
        }
    }

    /**
     * @param  list<array{0: string, 1: int, 2?: string}>  $columns
     */
    private static function columns(Worksheet $sheet, array $columns, string $last): void
    {
        foreach ($columns as $index => [$title, $width]) {
            $sheet->setCellValueExplicit([$index + 1, self::HEADER_ROW], $title, DataType::TYPE_STRING);
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }

        $style = $sheet->getStyle('A'.self::HEADER_ROW.":{$last}".self::HEADER_ROW);
        $style->getFont()->setBold(true)->getColor()->setRGB(self::HEADER_TEXT);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::HEADER_FILL);
        $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $style->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB(self::PRIMARY);
        $sheet->getRowDimension(self::HEADER_ROW)->setRowHeight(30);
    }

    /**
     * @param  list<array{0: string, 1: int, 2?: string}>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     */
    private static function body(Worksheet $sheet, array $columns, array $rows, string $last): void
    {
        if ($rows === []) {
            return;
        }

        $first = self::HEADER_ROW + 1;
        $end = self::HEADER_ROW + count($rows);

        foreach ($rows as $index => $cells) {
            $row = $first + $index;

            foreach ($columns as $column => $definition) {
                self::write($sheet, [$column + 1, $row], $definition[2] ?? self::TEXT, $cells[$column] ?? null);
            }

            if ($index % 2 === 1) {
                $sheet->getStyle("A{$row}:{$last}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::STRIPE);
            }
        }

        $body = $sheet->getStyle("A{$first}:{$last}{$end}");
        $body->getBorders()->getHorizontal()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::BORDER);
        $body->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

        foreach ($columns as $column => $definition) {
            $type = $definition[2] ?? self::TEXT;
            $style = $sheet->getStyle([$column + 1, $first, $column + 1, $end]);

            if ($type !== self::TEXT) {
                $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            if ($type === self::DATE) {
                $style->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }
        }

        $sheet->setAutoFilter('A'.self::HEADER_ROW.":{$last}{$end}");
    }

    /**
     * @param  array{int, int}  $cell
     */
    private static function write(Worksheet $sheet, array $cell, string $type, string|int|float|null $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ($type === self::DATE) {
            $date = Date::stringToExcel((string) $value);

            if ($date !== false) {
                $sheet->setCellValueExplicit($cell, $date, DataType::TYPE_NUMERIC);

                return;
            }
        }

        $isNumber = $type === self::NUMBER && ! is_string($value);
        $sheet->setCellValueExplicit($cell, $isNumber ? $value : (string) $value, $isNumber ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
    }
}
