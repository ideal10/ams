@php
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;

    $money = fn ($value): string => '$'.number_format(MoneyFactory::toWholeUnitDecimalString($value ?? MoneyFactory::zero()), 0, ',', '.');
@endphp

@include('pdf.document.header', [
    'title' => 'Acuerdo de pago impuesto predial',
    'panel' => [
        'No. Acuerdo de pago' => $agreement->consecutive,
        'Fecha de acuerdo' => DocumentDate::format($agreement->agreed_at),
    ],
])
@include('pdf.document.footer', [
    'document_created_at' => $agreement->created_at,
    'document_ip' => $agreement->ip,
])

@if($agreement->annulled_at)
    <div class="doc-state">anulado</div>
@endif

<main>
    <p class="doc-center doc-bold doc-emphasis" style="font-size: 11pt; margin: 4px 0 6px 0;">
        ACUERDO DE PAGO IMPUESTO PREDIAL<br>
        {{ mb_strtoupper(tenant()->name) }} - {{ mb_strtoupper($entitySettings->department ?? '') }}
    </p>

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
                <span class="doc-value">{{ implode(', ', $agreement->years ?? []) }}</span>
            </td>
            <td class="doc-center" style="width: 18%;">
                <span class="doc-label">Cuotas</span>
                <span class="doc-value doc-emphasis">{{ $agreement->installments->count() }}</span>
            </td>
            <td class="doc-right" style="width: 30%;">
                <span class="doc-label">Valor total del acuerdo</span>
                <span class="doc-value doc-emphasis">{{ $money($agreement->total_amount) }}</span>
            </td>
        </tr>
    </table>

    <p class="doc-section">Plan de pagos</p>
    <table class="doc-table">
        <thead>
            <tr>
                <th>Cuota</th>
                <th>Fecha de vencimiento</th>
                <th>Valor</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            @foreach($agreement->installments->sortBy('number') as $installment)
                <tr>
                    <td class="doc-center">{{ $installment->number }}</td>
                    <td class="doc-center">{{ DocumentDate::day($installment->due_date) }}</td>
                    <td class="doc-money">{{ $money($installment->amount) }}</td>
                    <td class="doc-center">{{ $installment->paid_at ? 'Pagada' : 'Pendiente' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</main>
