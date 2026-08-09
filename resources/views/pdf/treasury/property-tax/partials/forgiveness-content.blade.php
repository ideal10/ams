@php
    use App\Private\Support\Money\MoneyFactory;
@endphp

@include('pdf.treasury.partials.tenant-footer', [
    'document_created_at' => $forgiveness->created_at,
    'document_ip' => $forgiveness->ip,
])

@if($forgiveness->deleted_at)
    <div class="state">anulado</div>
@endif

<main>
    @include('pdf.treasury.partials.tenant-header', [
        'number_label' => 'No. Condonación',
        'number_value' => $forgiveness->consecutive,
        'date_label' => 'Fecha de registro',
        'date_value' => $forgiveness->created_at?->copy()->setTimezone('America/Bogota')->format('d/m/Y'),
    ])

    <table class="border-none">
        <tr>
            <td colspan="10" class="border-none bg-primary fw-bold text-center fs-3">Condonación de deuda predial</td>
        </tr>
    </table>

    <table>
        <tr class="bg-primary">
            <td colspan="6" class="fw-bold">No. de resolución</td>
        </tr>
        <tr>
            <td colspan="6">{{ $forgiveness->resolution_number }}</td>
        </tr>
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
            <td colspan="6" class="fw-bold">Motivo</td>
        </tr>
        <tr>
            <td colspan="6">{{ $forgiveness->reason }}</td>
        </tr>
    </table>

    <table class="body-table">
        <tr class="bg-primary">
            <th class="fs-0">Vigencias condonadas</th>
            <th class="fs-0">Monto condonado</th>
        </tr>
        <tr>
            <td class="fs-0">{{ collect($forgiveness->years)->join(', ') }}</td>
            <td class="fs-0">${{ number_format(MoneyFactory::toWholeUnitDecimalString($forgiveness->amount), 0, ',', '.') }}</td>
        </tr>
    </table>
</main>
