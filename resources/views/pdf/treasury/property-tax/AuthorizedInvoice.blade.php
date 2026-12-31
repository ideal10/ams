@php
    use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;
    use Milon\Barcode\Facades\DNS1DFacade;

    $assessments = $authorizedInvoice->assessments->sortByDesc('fiscal_year')->values();
    $flags = AssessmentLiquidationTable::flags($assessments);
    $rows = AssessmentLiquidationTable::rows($authorizedInvoice->printedYearAmounts());
    $totals = $assessments->count() > 1 ? AssessmentLiquidationTable::totals($rows) : null;

    $showBarcode = ! tenant()->mostrar_barcode || tenant()->mostrar_barcode === 'S';
    $barcodePng = ($showBarcode && $authorizedInvoice->barcode_bytes)
        ? DNS1DFacade::getBarcodePNG($authorizedInvoice->barcode_bytes, 'C128', 2, 80, [0, 0, 0], false)
        : null;
    $money = fn ($value): string => '$'.number_format(MoneyFactory::toWholeUnitDecimalString($value ?? MoneyFactory::zero()), 0, ',', '.');
@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => 'Factura autorizada impuesto predial',
            'panel' => [
                'No. Factura autorizada' => $authorizedInvoice->consecutive,
                'Fecha' => DocumentDate::format($authorizedInvoice->created_at),
                'Fecha límite de pago' => DocumentDate::format($authorizedInvoice->due_date),
            ],
        ])
        @include('pdf.document.footer', [
            'document_created_at' => $authorizedInvoice->created_at,
            'document_ip' => $authorizedInvoice->ip,
        ])

        @if($authorizedInvoice->annulled_at)
            <div class="doc-state">anulado</div>
        @endif

        <main>
            <p class="doc-section">Información del predio y del contribuyente</p>
            <table class="doc-fields">
                <tr>
                    <td>
                        <span class="doc-label">Predio</span>
                        <span class="doc-value">{{ $property->cadastral_code }}</span>
                    </td>
                    <td>
                        <span class="doc-label">Propietario</span>
                        <span class="doc-value">{{ $main_owner?->name }} ({{ $main_owner?->identification_number }})</span>
                    </td>
                    <td>
                        <span class="doc-label">Dirección</span>
                        <span class="doc-value">{{ $latest_record?->address }}</span>
                    </td>
                </tr>
            </table>

            <table class="doc-summary">
                <tr>
                    <td>
                        <span class="doc-label">Vigencias</span>
                        <span class="doc-value">{{ implode(', ', $authorizedInvoice->years ?? []) }}</span>
                    </td>
                    <td class="doc-right" style="width: 30%;">
                        <span class="doc-label">Valor total</span>
                        <span class="doc-value doc-emphasis">{{ $money($authorizedInvoice->amount) }}</span>
                    </td>
                </tr>
            </table>

            <p class="doc-section">Liquidación</p>
            @include('pdf.document.liquidation-table', [
                'assessments' => $assessments,
                'flags' => $flags,
                'rows' => $rows,
                'totals' => $totals,
            ])

            @if($barcodePng)
                <div class="doc-center" style="page-break-inside: avoid;">
                    <img src="data:image/png;base64,{{ $barcodePng }}" style="display: block; width: 140mm; height: 14mm; margin: 4mm auto 1mm auto;" alt="barcode">
                    <p class="doc-small">{{ $authorizedInvoice->barcode_string }}</p>
                </div>
            @endif
        </main>
    </body>
</html>
