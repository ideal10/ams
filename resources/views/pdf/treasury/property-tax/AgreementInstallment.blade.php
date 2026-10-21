<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
    </head>
    <body>
        @php
            use App\Private\Support\Money\MoneyFactory;

            $amount = '$'.number_format(MoneyFactory::toWholeUnitDecimalString($installment->amount), 0, ',', '.');
            $dueDate = $installment->due_date?->copy()->setTimezone('America/Bogota')->format('d/m/Y');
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
                        <h2>CUOTA DE ACUERDO DE PAGO DE PREDIAL</h2>
                    </td>
                </tr>
                <tr>
                    <td class="border-none fs-2">
                        <p>Predio: {{ $property->cadastral_code }}</p>
                        <p>Propietario: {{ $main_owner?->name }} ({{ $main_owner?->identification_number }})</p>
                        <p>Dirección: {{ $latest_record?->address }}</p>
                        <p>Descripción: Pago de la cuota número {{ $installment->number }} de {{ $agreement->installments->count() }} del acuerdo de pago</p>
                    </td>
                </tr>
            </table>

            @foreach(['COPIA CONTRIBUYENTE', 'COPIA BANCO'] as $copy)
                <table>
                    <tr class="bg-primary">
                        <th class="fw-bold" colspan="2">{{ $copy }}</th>
                    </tr>
                    <tr>
                        <td class="fw-bold">Pague hasta</td>
                        <td class="text-center">{{ $dueDate }}</td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Valor de la cuota</td>
                        <td class="text-center">{{ $amount }}</td>
                    </tr>
                </table>
            @endforeach
        </main>
    </body>
</html>
