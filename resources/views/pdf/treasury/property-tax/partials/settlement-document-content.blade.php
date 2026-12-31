@php
    use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;

    $money = fn ($value) => '$'.number_format((float) MoneyFactory::toWholeUnitDecimalString($value ?? MoneyFactory::zero()), 0, ',', '.');
    $pesos = fn (int $value) => '$'.number_format($value, 0, ',', '.');
    $rows = AssessmentLiquidationTable::summaryRows($document->printedYearAmounts());
    $processed_by_name = $document->creator?->name;
@endphp

@include('pdf.document.header', [
    'title' => $title,
    'panel' => [
        $number_label => $document->consecutive,
        'Fecha de registro' => DocumentDate::format($document->created_at),
    ],
])
@include('pdf.document.footer', [
    'document_created_at' => $document->created_at,
    'document_ip' => $document->ip,
])

@if($document->annulled_at)
    <div class="doc-state">anulado</div>
@endif

<main>
    <p class="doc-section">Información del predio</p>
    <table class="doc-fields">
        <tr>
            <td>
                <span class="doc-label">Referencia catastral</span>
                <span class="doc-value">{{ $property->cadastral_code }}</span>
            </td>
            <td>
                <span class="doc-label">Dirección</span>
                <span class="doc-value">{{ $latest_record?->address }}</span>
            </td>
            <td>
                <span class="doc-label">Propietario</span>
                <span class="doc-value">{{ $main_owner?->name }} ({{ $main_owner?->identification_number }})</span>
            </td>
        </tr>
    </table>

    <p class="doc-section">Soporte</p>
    <table class="doc-fields">
        <tr>
            @if($document->resolution_number)
                <td style="width: 35%;">
                    <span class="doc-label">Resolución</span>
                    <span class="doc-value">{{ $document->resolution_number }}</span>
                </td>
            @endif
            <td>
                <span class="doc-label">Documento soporte</span>
                <span class="doc-value">{{ $document->document_filename ?? 'Sin documento' }}</span>
            </td>
        </tr>
    </table>

    <p class="doc-section">Vigencias</p>
    <table class="doc-table">
        <thead>
            <tr>
                <th>Vigencia</th>
                <th>Impuesto y sobretasas</th>
                <th>Intereses</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $fiscal_year => $row)
                <tr>
                    <td class="doc-center">{{ $fiscal_year }}</td>
                    <td class="doc-money">{{ $pesos($row['total_value']) }}</td>
                    <td class="doc-money">{{ $pesos($row['total_interest']) }}</td>
                    <td class="doc-money">{{ $pesos($row['total']) }}</td>
                </tr>
            @empty
                <tr>
                    <td class="doc-center">{{ collect($years)->join(', ') }}</td>
                    <td colspan="3">Importado sin liquidación</td>
                </tr>
            @endforelse
            <tr class="doc-totals">
                <td class="doc-right" colspan="3">{{ $amount_label }}</td>
                <td class="doc-money">{{ $money($document->amount) }}</td>
            </tr>
        </tbody>
    </table>

    @if($processed_by_name)
        <p class="doc-small doc-muted" style="margin-top: 10px;">Procesado por: {{ mb_convert_case($processed_by_name, MB_CASE_TITLE) }}</p>
    @endif
</main>
