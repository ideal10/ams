@php
    use App\Office\Support\Money\MoneyFactory;
@endphp

@include('pdf.treasury.partials.tenant-footer', [
    'document_created_at' => $agreement->created_at,
    'document_ip' => $agreement->ip,
])

@if($agreement->annulled_at)
    <div class="state">anulado</div>
@endif

<main>
    @include('pdf.treasury.partials.tenant-header', [
        'number_label' => 'No. Acuerdo de pago',
        'number_value' => $agreement->consecutive,
        'date_label' => 'Fecha de acuerdo',
        'date_value' => $agreement->agreed_at?->copy()->setTimezone('America/Bogota')->format('d/m/Y'),
    ])

    <table class="border-none">
        <tr>
            <td class="border-none text-center">
                <h2>
                    ACUERDO DE PAGO IMPUESTO PREDIAL<br>
                    {{ mb_strtoupper(tenant()->name) }} - {{ mb_strtoupper($entitySettings->department ?? '') }}
                </h2>
            </td>
        </tr>
        <tr>
            <td class="border-none fs-2">
                <p>Predio: {{ $property->cadastral_code }}</p>
                <p>Propietario: {{ $main_owner?->name }} ({{ $main_owner?->identification_number }})</p>
                <p>Dirección: {{ $latest_record?->address }}</p>
                <p>Vigencias: {{ implode(', ', $agreement->years ?? []) }}</p>
                <p>Valor total del acuerdo: ${{ number_format(MoneyFactory::toWholeUnitDecimalString($agreement->total_amount), 0, ',', '.') }}</p>
            </td>
        </tr>
    </table>

    <table>
        <tr class="bg-primary">
            <th class="fw-bold">Cuota</th>
            <th class="fw-bold">Fecha de vencimiento</th>
            <th class="fw-bold">Valor</th>
            <th class="fw-bold">Estado</th>
        </tr>
        @foreach($agreement->installments->sortBy('number') as $installment)
            <tr>
                <td class="text-center">{{ $installment->number }}</td>
                <td class="text-center">{{ $installment->due_date?->copy()->setTimezone('America/Bogota')->format('d/m/Y') }}</td>
                <td class="text-center">${{ number_format(MoneyFactory::toWholeUnitDecimalString($installment->amount), 0, ',', '.') }}</td>
                <td class="text-center">{{ $installment->paid_at ? 'Pagada' : 'Pendiente' }}</td>
            </tr>
        @endforeach
    </table>
</main>
