@php
    use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;

    $money = fn ($amount) => '$'.number_format((float) MoneyFactory::toWholeUnitDecimalString($amount), 0, ',', '.');
    $lines = $declaration->lines->filter(fn ($line) => ! $line->amount->isZero() || $line->line->value >= 33);
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => 'Declaración de industria y comercio — '.$declaration->form_type->label(),
            'panel' => [
                'No. Declaración' => $declaration->number ?? 'Borrador',
                'Año gravable' => $declaration->fiscal_year.($declaration->period ? ' / '.$declaration->period : ''),
                'Versión' => $declaration->version,
                'Presentada' => DocumentDate::format($declaration->filed_on),
            ],
        ])
        @include('pdf.document.footer', ['document_created_at' => $declaration->filed_at])

        @if($declaration->status === DeclarationStatus::VOIDED)
            <div class="doc-state">anulada</div>
        @elseif($declaration->status === DeclarationStatus::DRAFT)
            <div class="doc-state">borrador</div>
        @endif

        <main>
            <p class="doc-section">Contribuyente</p>
            <table class="doc-fields">
                <tr>
                    <td>
                        <span class="doc-label">Nombre o razón social</span>
                        <span class="doc-value">{{ $declaration->taxpayer_name }}</span>
                    </td>
                    <td>
                        <span class="doc-label">Identificación</span>
                        <span class="doc-value">{{ $declaration->taxpayer_identification }}</span>
                    </td>
                    <td>
                        <span class="doc-label">Matrícula</span>
                        <span class="doc-value">{{ $declaration->taxpayer->registration_number ?? '—' }}</span>
                    </td>
                </tr>
            </table>

            @if($declaration->activities->isNotEmpty())
                <p class="doc-section">Actividades</p>
                <table class="doc-table">
                    <thead><tr><th>Código</th><th>Actividad</th><th class="doc-right">Ingresos</th><th class="doc-right">Tarifa (x mil)</th><th class="doc-right">Impuesto</th></tr></thead>
                    <tbody>
                        @foreach($declaration->activities as $activity)
                            <tr>
                                <td>{{ $activity->activity_code }}</td>
                                <td>{{ $activity->activity_name }}</td>
                                <td class="doc-money">{{ $money($activity->income) }}</td>
                                <td class="doc-right">{{ $activity->rate_per_mil }}</td>
                                <td class="doc-money">{{ $money($activity->tax) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            @if($declaration->withholdingDetails->isNotEmpty())
                <p class="doc-section">Retenciones practicadas</p>
                <table class="doc-table">
                    <thead><tr><th>Identificación</th><th>Nombre</th><th class="doc-right">Valor</th></tr></thead>
                    <tbody>
                        @foreach($declaration->withholdingDetails as $row)
                            <tr><td>{{ $row->identification }}</td><td>{{ $row->name }}</td><td class="doc-money">{{ $money($row->amount) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <p class="doc-section">Liquidación privada</p>
            <table class="doc-table">
                <tbody>
                    @foreach($lines as $line)
                        <tr>
                            <td style="width: 8%;">{{ $line->line->value }}</td>
                            <td>{{ $declaration->form_type->lineLabel($line->line) }}</td>
                            <td class="doc-money">{{ $money($line->amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <table class="doc-summary" style="margin-top: 6px;">
                <tr>
                    <td>
                        <span class="doc-label">Firma</span>
                        @forelse($declaration->signatures as $signature)
                            <span class="doc-value">{{ $signature->signer_name }} ({{ $signature->role->label() }}) — firmada en línea el {{ DocumentDate::format($signature->signed_at, 'd/m/Y H:i') }}</span>
                            <span class="doc-small doc-muted">Huella: {{ $signature->content_hash }}</span>
                        @empty
                            <span class="doc-value">{{ $declaration->filer?->name ? 'Recibida en ventanilla por '.$declaration->filer->name : 'Firmada en papel' }}</span>
                        @endforelse
                    </td>
                    @if($qr_png)
                        <td class="doc-right" style="width: 32mm;">
                            <img src="data:image/png;base64,{{ $qr_png }}" style="width: 26mm; height: 26mm;" alt="QR">
                            <span class="doc-small doc-muted">Verifique en {{ $verification_url }}</span>
                        </td>
                    @endif
                </tr>
            </table>
        </main>
    </body>
</html>
