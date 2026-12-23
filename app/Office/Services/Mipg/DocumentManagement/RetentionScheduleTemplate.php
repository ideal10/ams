<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Enums\Mipg\DocumentManagement\FinalDisposition;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The Excel a retention table is typed into and loaded from: a sheet with a
 * row per series or subseries, and one with the dependencies. A version
 * exported in it can be corrected and loaded again. The template is the same
 * one Financiero uses, so a table exported there loads here.
 */
final class RetentionScheduleTemplate
{
    public const int FIRST_ROW = 4;

    /** The last row with the drop-down lists. */
    private const int LISTED_ROWS = 1000;

    /** The most rows one file may bring. */
    private const int MAX_ROWS = 3000;

    /** Heading and width of each column, by the field of RetentionSeriesRow::fromInput(). */
    private const array COLUMNS = [
        'dependency_code' => ['Código dependencia *', 14], 'office_code' => ['Código de la oficina en la TRD', 16], 'series_code' => ['Código serie *', 12],
        'series_name' => ['Serie *', 34], 'subseries_code' => ['Código subserie', 12], 'subseries_name' => ['Subserie', 34],
        'document_types' => ['Tipos documentales (separados por ;)', 50], 'support' => ['Soporte *', 14], 'management_years' => ['Años archivo de gestión *', 14],
        'central_years' => ['Años archivo central *', 14], 'disposition' => ['Disposición final *', 14], 'procedure' => ['Procedimiento', 60],
    ];

    /**
     * @param  list<array{code: int, name: string}>  $dependencies
     * @param  list<array<string, mixed>>  $series  RetentionSeries::toRow(), empty for a blank template
     */
    public static function build(array $dependencies, array $series = []): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator('IDEAL 10')->setTitle('Tabla de Retención Documental');
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('TRD');
        self::heading($sheet, 'TABLA DE RETENCIÓN DOCUMENTAL', 'Una fila por serie, o por subserie si la serie las tiene. Los códigos de dependencia están en la otra hoja. Disposición: CT, S o E.', array_values(self::COLUMNS));

        foreach (array_values($series) as $index => $row) {
            foreach (array_keys(self::COLUMNS) as $position => $field) {
                $value = match ($field) {
                    'document_types' => implode('; ', $row['document_types']),
                    'support' => ArchiveSupport::from($row['support'])->label(),
                    default => $row[$field],
                };
                $sheet->setCellValueExplicit([$position + 1, self::FIRST_ROW + $index], $value, is_int($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }

        // Codes such as 01 keep their zero when they are typed.
        $last = max(self::LISTED_ROWS, self::FIRST_ROW + count($series));

        foreach (['B', 'C', 'E'] as $column) {
            $sheet->getStyle($column.self::FIRST_ROW.':'.$column.$last)->getNumberFormat()->setFormatCode('@');
        }

        $sheet->getStyle('A'.self::FIRST_ROW.':L'.$last)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        self::choices($sheet, 'H', $last, implode(',', ArchiveSupport::labels()));
        self::choices($sheet, 'K', $last, implode(',', array_keys(FinalDisposition::labels())));

        $list = $spreadsheet->createSheet();
        $list->setTitle('Dependencias');
        self::heading($list, 'DEPENDENCIAS DE LA ENTIDAD', 'Use el código en la hoja TRD.', [['Código', 12], ['Nombre', 60]]);

        foreach (array_values($dependencies) as $index => $dependency) {
            $list->setCellValue([1, self::FIRST_ROW + $index], $dependency['code']);
            $list->setCellValueExplicit([2, self::FIRST_ROW + $index], $dependency['name'], DataType::TYPE_STRING);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * The series of a filled template, or what is wrong in each row: one
     * wrong row rejects the whole file.
     *
     * @param  list<int>  $dependencies  the codes that exist
     * @return array{series: list<RetentionSeriesRow>, errors: list<string>}
     */
    public static function read(Spreadsheet $spreadsheet, array $dependencies): array
    {
        $sheet = $spreadsheet->getSheet(0);
        $highest = $sheet->getHighestDataRow();

        if ($highest - self::FIRST_ROW >= self::MAX_ROWS) {
            return ['series' => [], 'errors' => [RetentionSeriesRow::refusal('too_many_rows', ['max' => self::MAX_ROWS])->getMessage()]];
        }

        $series = [];
        $offices = [];
        $errors = [];

        for ($number = self::FIRST_ROW; $number <= $highest; $number++) {
            $input = [];

            foreach (array_keys(self::COLUMNS) as $position => $field) {
                $input[$field] = trim((string) $sheet->getCell([$position + 1, $number])->getFormattedValue());
            }

            if (implode('', $input) === '') {
                continue;
            }

            $input['document_types'] = preg_split('/[;\r\n]+/', $input['document_types']) ?: [];

            try {
                $row = RetentionSeriesRow::fromInput($input);

                if (! in_array($row->dependencyCode, $dependencies, true)) {
                    throw RetentionSeriesRow::refusal('dependency_unknown', ['dependency' => $row->dependencyCode]);
                }

                RetentionSeriesRow::add($series, $offices, $row);
            } catch (DocumentManagementException $e) {
                $errors[] = RetentionSeriesRow::refusal('at_line', ['row' => $number, 'reason' => $e->getMessage()])->getMessage();
            }
        }

        if ($series === [] && $errors === []) {
            $errors[] = RetentionSeriesRow::refusal('none', ['row' => self::FIRST_ROW])->getMessage();
        }

        return ['series' => $errors === [] ? array_values($series) : [], 'errors' => $errors];
    }

    /**
     * @param  list<array{0: string, 1: int}>  $columns
     */
    private static function heading(Worksheet $sheet, string $title, string $help, array $columns): void
    {
        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->setCellValue('A2', $help);
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9);
        ArchiveSpreadsheet::columns($sheet, self::FIRST_ROW - 1, $columns);
    }

    private static function choices(Worksheet $sheet, string $column, int $last, string $options): void
    {
        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)->setFormula1('"'.$options.'"');
        $sheet->setDataValidation($column.self::FIRST_ROW.':'.$column.$last, $validation);
    }
}
