@php
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;
@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => 'Histórico predial',
            'panel' => [
                'Fecha de consulta' => DocumentDate::format(now()),
                'Facturas' => $invoices->count(),
            ],
        ])
        @include('pdf.document.footer', [
            'document_created_at' => now(),
            'show_printed_at' => false,
        ])

        <main>
            <p class="doc-section">Información del predio y del contribuyente</p>
            <table class="doc-fields">
                <tr>
                    <td>
                        <span class="doc-label">Cédula catastral</span>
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

            <p class="doc-section">Facturas</p>
            <table class="doc-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Vigencias</th>
                        <th>Valor</th>
                        <th>Vencimiento</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoices as $invoice)
                        <tr>
                            <td class="doc-center">{{ $invoice->consecutive }}</td>
                            <td class="doc-center">{{ implode(', ', $invoice->years ?? []) }}</td>
                            <td class="doc-money">${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->amount), 0, ',', '.') }}</td>
                            <td class="doc-center">{{ DocumentDate::format($invoice->due_date) }}</td>
                            <td class="doc-center">
                                @if($invoice->annulled_at)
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
                            <td colspan="5" class="doc-center">Sin facturas generadas</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </main>
    </body>
</html>
