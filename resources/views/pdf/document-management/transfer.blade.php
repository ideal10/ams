{{--
    The record of a transfer (Acuerdo AGN 001 de 2024, art. 4.4.3); its
    inventory is printed apart. Who hands over and who receives sign by hand.

    Parameters: array $transfer (ArchiveTransferCatalog::detail()).
--}}
@php
    use App\Office\Services\Mipg\DocumentManagement\InventoryRow;

    [$returned, $accepted] = collect($transfer['files'])->partition(fn (array $file): bool => $file['is_accepted'] === false);
    $notes = trim("{$transfer['notes']}\n{$transfer['finishing_note']}");
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => 'Acta de transferencia',
            'panel' => ['Acta' => $transfer['number'], 'Fecha' => substr($transfer['finished_at'] ?: $transfer['sent_at'], 0, 10), 'Estado' => $transfer['status_label']],
        ])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr>
                <td><span class="doc-label">Transferencia</span><span class="doc-value">{{ $transfer['kind_label'] }}</span></td>
                <td><span class="doc-label">Dependencia</span><span class="doc-value">{{ $transfer['dependency_name'] }}</span></td>
            </tr>
            <tr>
                <td><span class="doc-label">Enviada</span><span class="doc-value">{{ $transfer['sent_at'] }} · {{ $transfer['sent_by'] }}</span></td>
                <td><span class="doc-label">Recibida</span><span class="doc-value">{{ $transfer['status'] === 'received' ? "{$transfer['finished_at']} · {$transfer['finished_by']}" : $transfer['status_label'] }}</span></td>
            </tr>
        </table>

        <p style="margin: 8px 0; line-height: 1.4;">{{ $transfer['dependency_name'] }} de {{ \App\Services\Pdf\DocumentIssuer::current()->name }} entrega {{ $accepted->count() }} expedientes cerrados, con {{ $accepted->sum('folios') }} folios y {{ $accepted->sum('electronic_count') }} documentos electrónicos, cuya retención se cumplió según la Tabla de Retención Documental. Se entregan con su inventario documental, que hace parte de esta acta. A estos expedientes no se les agregan documentos.</p>

        <table class="doc-table">
            <thead>
                <tr>
                    <th style="width: 15%">Código</th>
                    <th>Serie y subserie</th>
                    <th style="width: 12%">Expedientes</th>
                    <th style="width: 10%">Folios</th>
                    <th style="width: 24%">Fechas extremas</th>
                </tr>
            </thead>
            <tbody>
                @foreach(InventoryRow::bySeries($accepted) as $code => $series)
                    <tr>
                        <td>{{ $code }}</td>
                        <td>{{ $series['name'] }}</td>
                        <td class="doc-center">{{ $series['files'] }}</td>
                        <td class="doc-center">{{ $series['folios'] }}</td>
                        <td class="doc-center">{{ $series['from'] }} a {{ $series['to'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if($returned->isNotEmpty())
            <p class="doc-section">Expedientes devueltos</p>
            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="width: 14%">Expediente</th>
                        <th style="width: 45%">Asunto</th>
                        <th>Motivo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($returned as $file)
                        <tr>
                            <td class="doc-center">{{ $file['number'] }}</td>
                            <td>{{ $file['subject'] }}</td>
                            <td>{{ $file['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if($notes !== '')
            <table class="doc-fields">
                <tr><td><span class="doc-label">Observaciones</span><span class="doc-value">{!! nl2br(e($notes)) !!}</span></td></tr>
            </table>
        @endif

        @include('pdf.document-management.blank-signatures', ['labels' => ['Entrega', 'Recibe']])
    </body>
</html>
