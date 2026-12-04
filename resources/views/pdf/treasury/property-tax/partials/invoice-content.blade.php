@php
    use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;
    use Milon\Barcode\Facades\DNS1DFacade;

    $assessments = $invoice->assessments->sortByDesc('fiscal_year')->values();
    $flags = AssessmentLiquidationTable::flags($assessments);
    $totals = $assessments->count() > 1 ? AssessmentLiquidationTable::totals($assessments) : null;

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

    $inBundle = $in_bundle ?? false;

    /*
     * As many vigencias per page as fit at the normal row size, measured on
     * Letter renders (row pitch 13.8pt, content ending at 748pt): 37 on the
     * first page, below the property block, and 42 on the next ones, each
     * keeping one row of slack for a property block that wraps. The last page
     * also carries the totals, the amount due and the stubs at its foot, which
     * leave room for 18 rows on the first page and 23 on the next ones (three
     * fewer with the "pagada" badge, one fewer for the TOTAL row that closes
     * a table of several vigencias). When the rows left do not fit with them,
     * the last few vigencias move to the next page with the summary, so that
     * page never holds the stubs alone.
     */
    $rowsPerPage = ['first' => 37, 'next' => 42];
    $rowsWithSummary = ['first' => 18, 'next' => 23];
    $rowsCarriedToSummaryPage = 5;
    $paidRows = $invoice->paid_at ? 3 : 0;
    $totalsRows = $totals !== null ? 1 : 0;

    $chunks = collect();
    $remaining = $assessments->values();

    while ($remaining->isNotEmpty()) {
        $page = $chunks->isEmpty() ? 'first' : 'next';

        if ($remaining->count() <= $rowsWithSummary[$page] - $paidRows - $totalsRows) {
            $chunks->push($remaining);
            break;
        }

        $take = $remaining->count() <= $rowsPerPage[$page]
            ? $remaining->count() - $rowsCarriedToSummaryPage
            : $rowsPerPage[$page];

        $chunks->push($remaining->take($take));
        $remaining = $remaining->slice($take)->values();
    }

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

{{--
    The liquidation starts at the top and fills each page with as many
    vigencias as fit, the column totals closing the table. The amount due and
    the payment stubs follow the last rows, the stubs at the foot of the page;
    when they do not fit, the last vigencias go with them to the next page.
--}}
<main>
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

    @foreach($chunks as $chunk)
        {{-- page-break-before on the block that opens the page: a break element
             after a full page would itself spill over and leave a blank page. --}}
        <div @unless($loop->first) style="page-break-before: always;" @endunless>
            @if($inBundle && ! $loop->first)
                @include('pdf.document.header', $header + ['inline' => true])
            @endif
            <p class="doc-section">Liquidación{{ $loop->first ? '' : ' (continuación)' }}</p>
        </div>
        @include('pdf.document.liquidation-table', [
            'assessments' => $chunk,
            'flags' => $flags,
            'totals' => $loop->last ? $totals : null,
        ])
    @endforeach

    <table class="doc-summary">
        <tr>
            <td>
                <span class="doc-label">Pague hasta</span>
                <span class="doc-value doc-emphasis">{{ DocumentDate::format($invoice->due_date) }}</span>
            </td>
            @if($invoice->administrative_charge && ! $invoice->administrative_charge->isZero())
                <td>
                    <span class="doc-label">Cargo administrativo (incluido en el valor)</span>
                    <span class="doc-value">{{ $money($invoice->administrative_charge) }}</span>
                </td>
            @endif
            <td class="doc-right">
                <span class="doc-label">Valor a pagar</span>
                <span class="doc-value doc-emphasis">{{ $money($invoice->amount) }}</span>
            </td>
        </tr>
    </table>

    @if($invoice->paid_at)
        <div class="doc-badge">Factura pagada</div>
    @endif

    <div class="doc-foot">
        @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia contribuyente'])
        @include('pdf.treasury.property-tax.partials.invoice-stub', $stubData + ['copy_label' => 'Copia banco'])
    </div>
</main>
