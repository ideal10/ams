@php
    use App\Private\Support\Money\MoneyFactory;

    $money = fn ($value) => '$'.number_format((float) MoneyFactory::toWholeUnitDecimalString($value ?? MoneyFactory::zero()), 0, ',', '.');
    $processed_by_name = $document->creator?->name;
@endphp

@include('pdf.treasury.partials.tenant-footer', [
    'document_created_at' => $document->created_at,
    'document_ip' => $document->ip,
])

@if($document->deleted_at)
    <div class="state">anulado</div>
@endif

<main>
    @include('pdf.treasury.partials.tenant-header', [
        'number_label' => $number_label,
        'number_value' => $document->consecutive,
        'date_label' => 'Fecha de registro',
        'date_value' => $document->created_at?->copy()->setTimezone(config('app.user_timezone'))->format('d/m/Y'),
    ])

    <table class="border-none">
        <tr>
            <td colspan="10" class="border-none bg-primary fw-bold text-center fs-3">{{ $title }}</td>
        </tr>
    </table>

    <table>
        <tr class="bg-primary">
            <td colspan="6" class="fw-bold">Información del predio</td>
        </tr>
        <tr>
            <td colspan="2">
                <p class="fs-1 vertical-top fw-bold">Referencia catastral</p>
                <p class="fs-1">{{ $property->cadastral_code }}</p>
            </td>
            <td colspan="2">
                <p class="fs-1 vertical-top fw-bold">Dirección</p>
                <p class="fs-1">{{ $latest_record?->address }}</p>
            </td>
            <td colspan="2">
                <p class="fs-1 vertical-top fw-bold">Propietario</p>
                <p class="fs-1">{{ $main_owner?->name }} ({{ $main_owner?->identification_number }})</p>
            </td>
        </tr>
        <tr class="bg-primary">
            <td colspan="6" class="fw-bold">Soporte</td>
        </tr>
        <tr>
            @if($document->resolution_number)
                <td colspan="3">
                    <p class="fs-1 vertical-top fw-bold">Resolución</p>
                    <p class="fs-1">{{ $document->resolution_number }}</p>
                </td>
            @endif
            <td colspan="{{ $document->resolution_number ? 3 : 6 }}">
                <p class="fs-1 vertical-top fw-bold">Documento soporte</p>
                <p class="fs-1">{{ $document->document_filename ?? 'Sin documento' }}</p>
            </td>
        </tr>
    </table>

    <table class="body-table">
        <tr class="bg-primary">
            <th class="fs-0">Vigencia</th>
            <th class="fs-0">Impuesto y sobretasas</th>
            <th class="fs-0">Intereses</th>
            <th class="fs-0">Total</th>
        </tr>
        @forelse($document->assessments as $assessment)
            <tr>
                <td class="fs-0">{{ $assessment->fiscal_year }}</td>
                <td class="fs-0">{{ $money($assessment->total_value) }}</td>
                <td class="fs-0">{{ $money($assessment->total_interest) }}</td>
                <td class="fs-0">{{ $money($assessment->total) }}</td>
            </tr>
        @empty
            <tr>
                <td class="fs-0">{{ collect($years)->join(', ') }}</td>
                <td class="fs-0" colspan="3">Importado sin liquidación</td>
            </tr>
        @endforelse
        <tr>
            <td class="fs-0 fw-bold" colspan="3">{{ $amount_label }}</td>
            <td class="fs-0 fw-bold">{{ $money($document->amount) }}</td>
        </tr>
    </table>

    @if($processed_by_name)
        <table class="border-none">
            <tr>
                <td class="border-none fs-1">
                    <p>Procesado por: {{ mb_convert_case($processed_by_name, MB_CASE_TITLE) }}</p>
                </td>
            </tr>
        </table>
    @endif
</main>
