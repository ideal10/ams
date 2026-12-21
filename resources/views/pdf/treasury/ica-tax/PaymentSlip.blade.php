@php
    use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;

    $money = fn ($amount) => '$'.number_format((float) MoneyFactory::toWholeUnitDecimalString($amount), 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => 'Recibo oficial de pago de industria y comercio',
            'panel' => [
                'No. Recibo' => $slip->number,
                'Declaración' => ($declaration->number ?? '—').' ('.$declaration->fiscal_year.')',
                'Expedido' => DocumentDate::format($slip->issued_on),
            ],
        ])
        @include('pdf.document.footer', ['document_created_at' => $slip->created_at])

        @if($slip->status === PaymentSlipStatus::PAID)
            <div class="doc-state">pagado</div>
        @elseif($slip->status !== PaymentSlipStatus::OPEN)
            <div class="doc-state">{{ mb_strtolower($slip->status->label()) }}</div>
        @endif

        <main>
            <p class="doc-section">Contribuyente</p>
            <table class="doc-fields">
                <tr>
                    <td><span class="doc-label">Nombre o razón social</span><span class="doc-value">{{ $declaration->taxpayer_name }}</span></td>
                    <td><span class="doc-label">Identificación</span><span class="doc-value">{{ $declaration->taxpayer_identification }}</span></td>
                    <td><span class="doc-label">Formulario</span><span class="doc-value">{{ $declaration->form_type->label() }}{{ $slip->installment ? ' — cuota '.$slip->installment.' de '.$declaration->installments : '' }}</span></td>
                </tr>
            </table>

            <p class="doc-section">Detalle</p>
            <table class="doc-table">
                <tbody>
                    @foreach($slip->breakdown as $row)
                        <tr>
                            <td>{{ $row['concept_code'] ?? '' }}</td>
                            <td>{{ \App\Office\Enums\Treasury\Ledger\LedgerConcept::tryFrom($row['concept'])?->label() ?? $row['concept'] }}{{ ($row['kind'] ?? '') === 'interest' ? ' (intereses)' : '' }}</td>
                            <td class="doc-money">{{ $money(MoneyFactory::fromDecimalString($row['amount'])) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @foreach(['Copia contribuyente', 'Copia banco'] as $copy)
                <div style="page-break-inside: avoid;">
                    <div class="doc-cut"></div>
                    <p class="doc-small doc-bold doc-muted">{{ mb_strtoupper($copy) }}</p>
                    <table class="doc-summary" style="margin-top: 3px;">
                        <tr>
                            <td><span class="doc-label">Recibo</span><span class="doc-value doc-emphasis">{{ $slip->number }}</span></td>
                            <td><span class="doc-label">Pague hasta</span><span class="doc-value doc-emphasis">{{ DocumentDate::day($slip->expires_on) }}</span></td>
                            <td class="doc-right"><span class="doc-label">Total a pagar</span><span class="doc-value doc-emphasis">{{ $money($slip->total) }}</span></td>
                        </tr>
                    </table>
                    @if($barcode_png)
                        <div class="doc-center">
                            <img src="data:image/png;base64,{{ $barcode_png }}" style="display: block; width: 140mm; height: 14mm; margin: 1.5mm auto 0.5mm auto;" alt="barcode" />
                            <p class="doc-small">{{ $barcode_human }}</p>
                        </div>
                    @endif
                </div>
            @endforeach
        </main>
    </body>
</html>
