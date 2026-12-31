<?php

namespace App\Office\Exports\Treasury;

use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Settings;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MassPersuasiveInvoiceExport
{
    public function generate(PersuasiveInvoiceGeneration $generation): string
    {
        // Offload cell storage to disk instead of PhpSpreadsheet's in-memory-only
        // default — a batch spanning thousands of properties across 3 sheets can
        // otherwise exceed the queue worker's memory limit.
        Settings::setCache(new SpreadsheetCellCache);

        try {
            return $this->buildWorkbook($generation);
        } finally {
            Settings::setCache(null);
        }
    }

    private function buildWorkbook(PersuasiveInvoiceGeneration $generation): string
    {
        $spreadsheet = new Spreadsheet;

        // ── Facturación sheet ────────────────────────────────────────────
        $facturacion = $spreadsheet->getActiveSheet();
        $facturacion->setTitle('Facturación');

        $facturacion->fromArray([
            'Código Catastral', 'Matrícula', 'Propietario', 'Documento', 'Dirección',
            'Vigencias', '# Vigencias', 'Consecutivo',
            'Total Liquidación', 'Total Intereses', 'Desc. Incentivo', 'Desc. Intereses', 'Total',
        ], null, 'A1');

        $edadesHeaders = [
            'Código Catastral', 'Matrícula', 'Propietario', 'Documento', 'Dirección',
            'Consecutivo', 'Vigencia', 'Avalúo',
            'Predial', 'Bomberil', 'Ambiental', 'Alumbrado',
            'Total Liquidación', 'Días de Mora',
            'Int. Predial', 'Sobretasa', 'Int. Alumbrado',
            'Total Intereses', 'Desc. Incentivo', 'Desc. Intereses', 'Total',
        ];

        // ── Facturación por edades sheet ─────────────────────────────────
        $porEdades = $spreadsheet->createSheet();
        $porEdades->setTitle('Facturación por edades');
        $porEdades->fromArray($edadesHeaders, null, 'A1');

        // ── Facturación años ant. sheet ──────────────────────────────────
        $porEdadesConAnt = $spreadsheet->createSheet();
        $porEdadesConAnt->setTitle('Facturación años ant.');
        $porEdadesConAnt->fromArray($edadesHeaders, null, 'A1');

        $facturacionRow = 2;
        $porEdadesRow = 2;
        $porEdadesConAntRow = 2;

        PersuasiveInvoice::where('persuasive_invoice_generation_id', $generation->id)
            ->notAnnulled()
            ->with(['assessments.details', 'assessments.record', 'property.owners'])
            ->each(function (PersuasiveInvoice $invoice) use (
                $facturacion, $porEdades, $porEdadesConAnt,
                &$facturacionRow, &$porEdadesRow, &$porEdadesConAntRow
            ) {
                $property = $invoice->property;
                $owner = $property?->owners
                    ?->sortByDesc('fiscal_year')
                    ->sortByDesc('is_main')
                    ->first();

                $cadastralCode = $property?->cadastral_code;
                $registrationNumber = $property?->registration_number;
                $ownerName = $owner?->name;
                $ownerDoc = $owner?->identification_number;

                $years = [];
                $totalValue = MoneyFactory::zero();
                $totalInterest = MoneyFactory::zero();
                $totalIncentiveDiscount = MoneyFactory::zero();
                $totalInterestDiscount = MoneyFactory::zero();
                $total = MoneyFactory::zero();

                $conceptValue = fn ($assessment, string $type) => $assessment->details->firstWhere('type', $type)?->value ?? MoneyFactory::zero();
                $conceptInterest = fn ($assessment, string $type) => $assessment->details->firstWhere('type', $type)?->interest ?? MoneyFactory::zero();

                foreach ($invoice->assessments->sortByDesc('fiscal_year') as $assessment) {
                    $years[] = $assessment->fiscal_year;
                    $totalValue = $totalValue->add($assessment->total_value);
                    $totalInterest = $totalInterest->add($assessment->total_interest);
                    $totalIncentiveDiscount = $totalIncentiveDiscount->add($assessment->total_incentive_discount);
                    $totalInterestDiscount = $totalInterestDiscount->add($assessment->total_interest_discount);
                    $total = $total->add($assessment->total);

                    $address = $assessment->record?->address;

                    $assessmentRow = [
                        $cadastralCode,
                        $registrationNumber,
                        $ownerName,
                        $ownerDoc,
                        $address,
                        $invoice->consecutive,
                        $assessment->fiscal_year,
                        MoneyFactory::toWholeUnitDecimalString($assessment->record?->appraisal_value ?? MoneyFactory::zero()),
                        MoneyFactory::toWholeUnitDecimalString($conceptValue($assessment, 'property')),
                        MoneyFactory::toWholeUnitDecimalString($conceptValue($assessment, 'fire_department')),
                        MoneyFactory::toWholeUnitDecimalString($conceptValue($assessment, 'environmental')),
                        MoneyFactory::toWholeUnitDecimalString($conceptValue($assessment, 'street_lighting')),
                        MoneyFactory::toWholeUnitDecimalString($assessment->total_value),
                        $assessment->days_of_delay,
                        MoneyFactory::toWholeUnitDecimalString($conceptInterest($assessment, 'property')),
                        MoneyFactory::toWholeUnitDecimalString($conceptInterest($assessment, 'fire_department')->add($conceptInterest($assessment, 'environmental'))),
                        MoneyFactory::toWholeUnitDecimalString($conceptInterest($assessment, 'street_lighting')),
                        MoneyFactory::toWholeUnitDecimalString($assessment->total_interest),
                        MoneyFactory::toWholeUnitDecimalString($assessment->total_incentive_discount),
                        MoneyFactory::toWholeUnitDecimalString($assessment->total_interest_discount),
                        MoneyFactory::toWholeUnitDecimalString($assessment->total),
                    ];

                    $porEdades->fromArray($assessmentRow, null, "A{$porEdadesRow}");
                    $porEdadesConAnt->fromArray($assessmentRow, null, "A{$porEdadesConAntRow}");

                    $porEdadesRow++;
                    $porEdadesConAntRow++;
                }

                // Prior years collapsed row — only on the (años ant.) sheet
                $priorAmount = $invoice->prior_years_amount ?? MoneyFactory::zero();
                if ($priorAmount->isPositive()) {
                    $priorLabel = $invoice->prior_years_from && $invoice->prior_years_to
                        ? "AÑOS ANTERIORES ({$invoice->prior_years_from}-{$invoice->prior_years_to})"
                        : 'AÑOS ANTERIORES';

                    $address = $invoice->assessments->first()?->record?->address;
                    $priorInterest = $invoice->prior_years_interest ?? MoneyFactory::zero();

                    $porEdadesConAnt->fromArray([
                        $cadastralCode,
                        $registrationNumber,
                        $ownerName,
                        $ownerDoc,
                        $address,
                        $invoice->consecutive,
                        $priorLabel,
                        null,
                        MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_predial ?? MoneyFactory::zero()),
                        MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_sobretasa ?? MoneyFactory::zero()),
                        null,
                        null,
                        null,
                        null,
                        null,
                        MoneyFactory::toWholeUnitDecimalString($priorInterest),
                        null,
                        MoneyFactory::toWholeUnitDecimalString($priorInterest),
                        MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_descuento ?? MoneyFactory::zero()),
                        null,
                        MoneyFactory::toWholeUnitDecimalString($priorAmount),
                    ], null, "A{$porEdadesConAntRow}");

                    $porEdadesConAntRow++;
                }

                $address = $invoice->assessments->first()?->record?->address;
                $years = array_unique($years);
                sort($years);

                $facturacion->fromArray([
                    $cadastralCode,
                    $registrationNumber,
                    $ownerName,
                    $ownerDoc,
                    $address,
                    implode(', ', $years),
                    count($years),
                    $invoice->consecutive,
                    MoneyFactory::toWholeUnitDecimalString($totalValue),
                    MoneyFactory::toWholeUnitDecimalString($totalInterest),
                    MoneyFactory::toWholeUnitDecimalString($totalIncentiveDiscount),
                    MoneyFactory::toWholeUnitDecimalString($totalInterestDiscount),
                    MoneyFactory::toWholeUnitDecimalString($total),
                ], null, "A{$facturacionRow}");

                $facturacionRow++;
            });

        // ── Pretty printing ──────────────────────────────────────────────
        $edadesMoneyCols = ['H', 'I', 'J', 'K', 'L', 'M', 'O', 'P', 'Q', 'R', 'S', 'T', 'U'];
        self::applySheetStyle($facturacion, 'A1:M1', ['I', 'J', 'K', 'L', 'M']);
        self::applySheetStyle($porEdades, 'A1:U1', $edadesMoneyCols);
        self::applySheetStyle($porEdadesConAnt, 'A1:U1', $edadesMoneyCols);

        $spreadsheet->setActiveSheetIndex(0);

        // ── Save ─────────────────────────────────────────────────────────
        $disk = Storage::disk('local');
        $folder = 'private/persuasive-invoices/'.$generation->id;
        $disk->makeDirectory($folder);

        $relativePath = $folder.'/export.xlsx';
        (new Xlsx($spreadsheet))->save($disk->path($relativePath));

        return $relativePath;
    }

    /**
     * @param  string[]  $moneyColumns  Column letters to format as currency (#,##0)
     */
    private static function applySheetStyle(Worksheet $sheet, string $headerRange, array $moneyColumns): void
    {
        $sheet->getStyle($headerRange)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'D9E1F2'],
            ],
        ]);

        $sheet->freezePane('A2');

        $highestCol = $sheet->getHighestColumn();
        for ($col = 'A'; $col <= $highestCol; $col++) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
            if ($col === 'Z') {
                break;
            }
        }

        $lastRow = $sheet->getHighestRow();
        if ($lastRow > 1) {
            foreach ($moneyColumns as $colLetter) {
                $sheet->getStyle("{$colLetter}2:{$colLetter}{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode('#,##0');
            }
        }
    }
}
