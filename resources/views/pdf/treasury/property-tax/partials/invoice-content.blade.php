@php
    use App\Private\Helpers\Treasury\AssessmentLiquidationTable;
    use App\Private\Support\Money\MoneyFactory;
    use Milon\Barcode\Facades\DNS1DFacade;

    // v0.1 pagination: 27 vigencia rows per page, stubs fit under a table of <= 7 rows.
    $rowsPerPage = 27;
    $stubRowLimit = 7;

    $assessments = $invoice->assessments->sortByDesc('fiscal_year')->values();
    $flags = AssessmentLiquidationTable::flags($assessments);
    $totals = $assessments->count() > 1 ? AssessmentLiquidationTable::totals($assessments) : null;
    $chunks = $assessments->chunk($rowsPerPage);

    $years = $invoice->years ?? [];
    $billedPeriod = $years ? min($years).' - '.max($years) : '';

    // v0.1 default-on gating: hidden only when mostrar_barcode is set and not 'S'.
    $showBarcode = ! tenant()->mostrar_barcode || tenant()->mostrar_barcode === 'S';
    $barcodePng = null;

    if ($showBarcode && $invoice->barcode_bytes) {
        $barcodePng = DNS1DFacade::getBarcodePNG($invoice->barcode_bytes, 'C128', 2, 80, [0, 0, 0], false);
    }

    $stubData = [
        'invoice' => $invoice,
        'property' => $property,
        'billed_period' => $billedPeriod,
        'barcode_png' => $barcodePng,
        'barcode_human' => $invoice->barcode_string,
    ];

    $lastChunkRows = $chunks->isNotEmpty() ? $chunks->last()->count() : 0;
    $stubsFitOnLastPage = $lastChunkRows <= $stubRowLimit;
    $inBundle = $in_bundle ?? false;
@endphp

@unless($inBundle)
    @include('pdf.treasury.partials.tenant-footer', [
        'document_created_at' => $invoice->created_at,
        'document_ip' => $invoice->ip,
    ])

    @if($invoice->deleted_at)
        <div class="state">anulado</div>
    @endif
@endunless

<main>
    @foreach($chunks as $chunk)
        <div>
            @include('pdf.treasury.partials.tenant-header', [
                'number_label' => 'No. de recibo',
                'number_value' => $invoice->consecutive,
                'date_label' => 'Fecha de liquidación',
                'date_value' => $invoice->created_at?->copy()->setTimezone('America/Bogota')->format('d/m/Y'),
            ])
            <table class="border-none">
                <tr>
                    <td colspan="10" class="border-none bg-primary fw-bold text-center fs-3">Recibo de cobro impuesto predial unificado</td>
                </tr>
            </table>
            <table>
                <tr>
                    <td colspan="2">
                        <p class="fs-1 vertical-top fw-bold">Referencia Catastral</p>
                        <p class="fs-1">{{ $property->cadastral_code }}</p>
                    </td>
                    @if($property->registration_number)
                        <td>
                            <p class="fs-1 vertical-top fw-bold">Matrícula Inmobiliaria</p>
                            <p class="fs-1">{{ $property->registration_number }}</p>
                        </td>
                    @endif
                    <td colspan="2">
                        <p class="fs-1 vertical-top fw-bold">Dirección</p>
                        <p class="fs-1">{{ $property->latest_record?->address }}</p>
                    </td>
                </tr>
                <tr>
                    <td>
                        <p class="fs-1 vertical-top fw-bold">Nombres y apellidos</p>
                        <p class="fs-1">{{ $property->latest_main_owner?->name }}</p>
                    </td>
                    <td colspan="2">
                        <p class="fs-1 vertical-top fw-bold">Identificación</p>
                        <p class="fs-1">{{ $property->latest_main_owner?->identification_number }}</p>
                    </td>
                    <td>
                        <p class="fs-1 vertical-top fw-bold">Área del terreno </p>
                        <p class="fs-1">{{ $property->latest_record?->hectares }} Ha - {{ $property->latest_record?->square_meters }} m2</p>
                    </td>
                    <td>
                        <p class="fs-1 vertical-top fw-bold">Área construida</p>
                        <p class="fs-1">{{ $property->latest_record?->built_area }} m2</p>
                    </td>
                </tr>
            </table>
        </div>

        @include('pdf.treasury.partials.liquidation-table', [
            'assessments' => $chunk,
            'flags' => $flags,
            'totals' => $totals,
        ])

        <table>
            <tr>
                <td class="fs-2 bg-primary fw-bold">
                    Pague hasta
                </td>
                <td class="text-center">
                    <p class="fs-0 vertical-top fw-bold">Fecha</p>
                    <p class="fs-0">{{ $invoice->due_date?->copy()->setTimezone('America/Bogota')->format('d/m/Y') }}</p>
                </td>
                <td class="text-right">
                    <p class="fs-0 vertical-top fw-bold">Valor</p>
                    <p class="fs-0">${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->amount), 0, ',', '.') }}</p>
                </td>
            </tr>
            @if($invoice->administrative_charge && ! $invoice->administrative_charge->isZero())
                <tr>
                    <td class="fs-0 fw-bold" colspan="2">Cargo administrativo (incluido en el valor)</td>
                    <td class="fs-0 text-right">${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->administrative_charge), 0, ',', '.') }}</td>
                </tr>
            @endif
            @if($invoice->paid_at)
                <tr>
                    <td class="fs-2 bg-green-400 fw-bold text-center" colspan="3">
                        Factura Pagada
                    </td>
                </tr>
            @endif
        </table>

        @if($loop->last && $stubsFitOnLastPage)
            <table class="border-none">
                @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia contribuyente'])
                @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia banco'])
            </table>
        @endif

        @unless($loop->last)
            <div style="page-break-after: always;"></div>
        @endunless
    @endforeach

    @unless($stubsFitOnLastPage)
        <div style="page-break-after: always;"></div>
        <table class="border-none">
            @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia contribuyente'])
            @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia banco'])
        </table>
    @endunless
</main>
