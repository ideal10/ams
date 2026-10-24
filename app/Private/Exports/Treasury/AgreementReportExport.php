<?php

namespace App\Private\Exports\Treasury;

use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Spreadsheet version of the agreements list: one row per agreement with its
 * payment progress, mirroring the legacy "reporte de acuerdos de pago".
 */
class AgreementReportExport
{
    /**
     * @param  Collection<int, Agreement>  $agreements  Loaded with `withPaymentProgress()` and `property`.
     */
    public function write(Collection $agreements, string $path): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Acuerdos de pago');

        $sheet->fromArray([
            'Consecutivo', 'Código catastral', 'Propietario', 'Documento', 'Vigencias', 'Fecha del acuerdo',
            'Valor total', 'Cuotas', 'Cuotas pagadas', 'Abonado', 'Saldo', 'Estado',
        ], null, 'A1');

        $row = 2;

        foreach ($agreements as $agreement) {
            $owner = $agreement->property?->latest_main_owner;
            $paid = MoneyFactory::fromDecimalString((string) ($agreement->paid_amount ?? '0'));

            $sheet->fromArray([
                $agreement->consecutive,
                $agreement->property?->cadastral_code,
                $owner?->name,
                $owner?->identification_number,
                implode(', ', $agreement->years ?? []),
                $agreement->agreed_at?->copy()->setTimezone('America/Bogota')->format('d/m/Y'),
                MoneyFactory::toWholeUnitDecimalString($agreement->total_amount),
                $agreement->installments_count,
                $agreement->paid_installments_count,
                MoneyFactory::toWholeUnitDecimalString($paid),
                MoneyFactory::toWholeUnitDecimalString($agreement->total_amount->subtract($paid)),
                $this->statusLabel($agreement),
            ], null, "A{$row}");

            $row++;
        }

        (new Xlsx($spreadsheet))->save($path);
    }

    private function statusLabel(Agreement $agreement): string
    {
        return match (true) {
            $agreement->annulled_at !== null => 'Anulado',
            $agreement->paid_at !== null => 'Pagado',
            default => 'Vigente',
        };
    }
}
