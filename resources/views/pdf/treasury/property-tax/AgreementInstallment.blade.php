@php
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;

    $amount = '$'.number_format(MoneyFactory::toWholeUnitDecimalString($installment->amount), 0, ',', '.');
    $dueDate = DocumentDate::day($installment->due_date);
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => 'Cuota de acuerdo de pago de predial',
            'panel' => [
                'No. Acuerdo de pago' => $agreement->consecutive,
                'Fecha de acuerdo' => DocumentDate::format($agreement->agreed_at),
                'Cuota' => $installment->number.' de '.$agreement->installments->count(),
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
                <tr>
                    <td colspan="3">
                        <span class="doc-label">Descripción</span>
                        <span class="doc-value">Pago de la cuota número {{ $installment->number }} de {{ $agreement->installments->count() }} del acuerdo de pago</span>
                    </td>
                </tr>
            </table>

            @foreach(['Copia contribuyente', 'Copia banco'] as $copy)
                <div style="page-break-inside: avoid;">
                    <div class="doc-cut"></div>
                    <p class="doc-small doc-bold doc-muted">{{ mb_strtoupper($copy) }}</p>
                    <table class="doc-summary" style="margin-top: 3px;">
                        <tr>
                            <td>
                                <span class="doc-label">Pague hasta</span>
                                <span class="doc-value doc-emphasis">{{ $dueDate }}</span>
                            </td>
                            <td class="doc-right">
                                <span class="doc-label">Valor de la cuota</span>
                                <span class="doc-value doc-emphasis">{{ $amount }}</span>
                            </td>
                        </tr>
                    </table>
                </div>
            @endforeach
        </main>
    </body>
</html>
