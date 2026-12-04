@php
    use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;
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
    $money = fn ($value): string => '$'.number_format(MoneyFactory::toWholeUnitDecimalString($value), 0, ',', '.');

    $header = [
        'title' => 'Recibo de cobro impuesto predial unificado',
        'panel' => [
            'No. de recibo' => $invoice->consecutive,
            'Fecha de liquidación' => DocumentDate::format($invoice->created_at),
            'Periodo' => $billedPeriod,
        ],
    ];
@endphp

@unless($inBundle)
    @include('pdf.document.header', $header)
    @include('pdf.document.footer', [
        'document_created_at' => $invoice->created_at,
        'document_ip' => $invoice->ip,
    ])

    @if($invoice->deleted_at)
        <div class="doc-state">anulado</div>
    @endif
@endunless

<main>
    @foreach($chunks as $chunk)
        @if($inBundle)
            @include('pdf.document.header', $header + ['inline' => true])
        @endif

        <p class="doc-section">Información del predio y del contribuyente</p>
        <table class="doc-fields">
            <tr>
                <td colspan="2">
                    <span class="doc-label">Referencia catastral</span>
                    <span class="doc-value">{{ $property->cadastral_code }}</span>
                </td>
                @if($property->registration_number)
                    <td>
                        <span class="doc-label">Matrícula inmobiliaria</span>
                        <span class="doc-value">{{ $property->registration_number }}</span>
                    </td>
                @endif
                <td colspan="{{ $property->registration_number ? 2 : 3 }}">
                    <span class="doc-label">Dirección</span>
                    <span class="doc-value">{{ $property->latest_record?->address }}</span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="doc-label">Nombres y apellidos</span>
                    <span class="doc-value">{{ $property->latest_main_owner?->name }}</span>
                </td>
                <td>
                    <span class="doc-label">Identificación</span>
                    <span class="doc-value">{{ $property->latest_main_owner?->identification_number }}</span>
                </td>
                <td>
                    <span class="doc-label">Área del terreno</span>
                    <span class="doc-value">{{ $property->latest_record?->hectares }} Ha - {{ $property->latest_record?->square_meters }} m2</span>
                </td>
                <td colspan="2">
                    <span class="doc-label">Área construida</span>
                    <span class="doc-value">{{ $property->latest_record?->built_area }} m2</span>
                </td>
            </tr>
        </table>

        <p class="doc-section">Liquidación</p>
        @include('pdf.document.liquidation-table', [
            'assessments' => $chunk,
            'flags' => $flags,
            'totals' => $totals,
        ])

        <table class="doc-summary">
            <tr>
                <td>
                    <span class="doc-label">Pague hasta</span>
                    <span class="doc-value doc-emphasis">{{ DocumentDate::format($invoice->due_date) }}</span>
                </td>
                <td class="doc-right">
                    <span class="doc-label">Valor a pagar</span>
                    <span class="doc-value doc-emphasis">{{ $money($invoice->amount) }}</span>
                </td>
            </tr>
        </table>

        @if($invoice->administrative_charge && ! $invoice->administrative_charge->isZero())
            <table class="doc-fields">
                <tr>
                    <td><span class="doc-value">Cargo administrativo (incluido en el valor)</span></td>
                    <td class="doc-money"><span class="doc-value">{{ $money($invoice->administrative_charge) }}</span></td>
                </tr>
            </table>
        @endif

        @if($invoice->paid_at)
            <div class="doc-badge">Factura pagada</div>
        @endif

        @if($loop->last && $stubsFitOnLastPage)
            @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia contribuyente'])
            @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia banco'])
        @endif

        @unless($loop->last)
            <div class="doc-page-break"></div>
        @endunless
    @endforeach

    @unless($stubsFitOnLastPage)
        <div class="doc-page-break"></div>
        @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia contribuyente'])
        @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia banco'])
    @endunless
</main>
