@php
    use App\Private\Support\Money\MoneyFactory;
@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
    </head>
    <body>
        @include('pdf.treasury.partials.tenant-footer', [
            'document_created_at' => now(),
            'document_ip' => null,
        ])

        <main>
            @include('pdf.treasury.partials.tenant-header', [
                'number_label' => 'Cédula Catastral',
                'number_value' => $property->cadastral_code,
                'date_label' => 'Fecha de consulta',
                'date_value' => now()->setTimezone('America/Bogota')->format('d/m/Y'),
            ])

            <table class="border-none">
                <tr>
                    <td class="border-none text-center">
                        <h2>HISTÓRICO PREDIAL</h2>
                    </td>
                </tr>
                <tr>
                    <td class="border-none fs-2">
                        <p>Propietario: {{ $main_owner?->name }} ({{ $main_owner?->identification_number }})</p>
                        <p>Dirección: {{ $latest_record?->address }}</p>
                    </td>
                </tr>
            </table>

            <table>
                <tr class="bg-primary">
                    <th class="fw-bold">#</th>
                    <th class="fw-bold">Vigencias</th>
                    <th class="fw-bold">Valor</th>
                    <th class="fw-bold">Vencimiento</th>
                    <th class="fw-bold">Estado</th>
                </tr>
                @forelse($invoices as $invoice)
                    <tr>
                        <td class="text-center">{{ $invoice->consecutive }}</td>
                        <td class="text-center">{{ implode(', ', $invoice->years ?? []) }}</td>
                        <td class="text-center">${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->amount), 0, ',', '.') }}</td>
                        <td class="text-center">{{ $invoice->due_date?->copy()->setTimezone('America/Bogota')->format('d/m/Y') }}</td>
                        <td class="text-center">
                            @if($invoice->deleted_at)
                                Anulada
                            @elseif($invoice->paid_at)
                                Pagada
                            @else
                                Activa
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center">Sin facturas generadas</td>
                    </tr>
                @endforelse
            </table>
        </main>
    </body>
</html>
