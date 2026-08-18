@php
    use App\Private\Helpers\Treasury\AssessmentLiquidationTable;
    use App\Private\Support\Money\MoneyFactory;
    use Milon\Barcode\Facades\DNS1DFacade;

    $assessments = $authorizedInvoice->assessments->sortByDesc('fiscal_year')->values();
    $flags = AssessmentLiquidationTable::flags($assessments);
    $totals = $assessments->count() > 1 ? AssessmentLiquidationTable::totals($assessments) : null;

    $showBarcode = ! tenant()->mostrar_barcode || tenant()->mostrar_barcode === 'S';
    $barcodePng = ($showBarcode && $authorizedInvoice->barcode_bytes)
        ? DNS1DFacade::getBarcodePNG($authorizedInvoice->barcode_bytes, 'C128', 2, 80, [0, 0, 0], false)
        : null;
@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
    </head>
    <body>
        @include('pdf.treasury.partials.tenant-footer', [
            'document_created_at' => $authorizedInvoice->created_at,
            'document_ip' => $authorizedInvoice->ip,
        ])

        @if($authorizedInvoice->deleted_at)
            <div class="state">anulado</div>
        @endif

        <main>
            @include('pdf.treasury.partials.tenant-header', [
                'number_label' => 'No. Factura Autorizada',
                'number_value' => $authorizedInvoice->consecutive,
                'date_label' => 'Fecha límite de pago',
                'date_value' => $authorizedInvoice->due_date?->copy()->setTimezone('America/Bogota')->format('d/m/Y'),
            ])

            <table class="border-none">
                <tr>
                    <td class="border-none fs-2">
                        <p>Predio: {{ $property->cadastral_code }}</p>
                        <p>Propietario: {{ $main_owner?->name }} ({{ $main_owner?->identification_number }})</p>
                        <p>Dirección: {{ $latest_record?->address }}</p>
                        <p>Vigencias: {{ implode(', ', $authorizedInvoice->years ?? []) }}</p>
                        <p class="fw-bold">Valor total: ${{ number_format(MoneyFactory::toWholeUnitDecimalString($authorizedInvoice->amount), 0, ',', '.') }}</p>
                    </td>
                </tr>
            </table>

            @include('pdf.treasury.partials.liquidation-table', [
                'assessments' => $assessments,
                'flags' => $flags,
                'totals' => $totals,
            ])

            @if($barcodePng)
                <table class="border-none">
                    <tr>
                        <td class="border-none text-center">
                            <img src="{{ $barcodePng }}" alt="barcode">
                            <p class="fs-1">{{ $authorizedInvoice->barcode_string }}</p>
                        </td>
                    </tr>
                </table>
            @endif
        </main>
    </body>
</html>
