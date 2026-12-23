{{--
    The record of an elimination (Acuerdo AGN 001 de 2024, art. 4.5.4): the
    series with their extreme dates and volume, the tables that allow it, the
    publication and the observations. The president and the technical
    secretary of the committee sign by hand.

    Parameters: array $elimination (ArchiveEliminationCatalog::detail()).
--}}
@php
    use App\Office\Services\Mipg\DocumentManagement\InventoryRow;

    $files = array_filter($elimination['files'], fn (array $file): bool => $file['excluded_reason'] === '');
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => 'Acta de eliminación documental',
            'panel' => ['Acta' => $elimination['record_number'] ?: 'Proyecto', 'Fecha' => $elimination['record_date'] ?? 'Pendiente', 'Eliminación' => $elimination['number']],
        ])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr><td colspan="2"><span class="doc-label">Motivo</span><span class="doc-value">{{ $elimination['reason'] }}</span></td></tr>
            <tr>
                <td style="width: 40%"><span class="doc-label">Inventario publicado</span><span class="doc-value">{{ $elimination['published_from'] === null ? 'Pendiente' : "Del {$elimination['published_from']} al {$elimination['published_until']}" }}</span></td>
                <td><span class="doc-label">Dónde</span><span class="doc-value">{{ $elimination['published_at_place'] }}</span></td>
            </tr>
        </table>

        <p class="doc-section">Series que se eliminan</p>
        <table class="doc-table">
            <thead>
                <tr>
                    <th style="width: 14%">Código</th>
                    <th>Serie y subserie</th>
                    <th style="width: 22%">Fechas extremas</th>
                    <th style="width: 12%">Expedientes</th>
                    <th style="width: 24%">Volumen</th>
                </tr>
            </thead>
            <tbody>
                @foreach(InventoryRow::bySeries($files) as $code => $series)
                    <tr>
                        <td>{{ $code }}</td>
                        <td>{{ $series['name'] }}</td>
                        <td class="doc-center">{{ $series['from'] }} a {{ $series['to'] }}</td>
                        <td class="doc-center">{{ $series['files'] }}</td>
                        <td>{{ implode(', ', array_filter([$series['folios'] ? "{$series['folios']} folios" : '', $series['electronic'] ? "{$series['electronic']} electrónicos (".InventoryRow::size($series['size']).')' : ''])) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="doc-section">Tablas de Retención Documental</p>
        <table class="doc-table">
            <thead>
                <tr>
                    <th style="width: 25%">Tabla</th>
                    <th style="width: 25%">Acto de aprobación</th>
                    <th style="width: 25%">Convalidación</th>
                    <th>Registro RUSD</th>
                </tr>
            </thead>
            <tbody>
                @foreach($elimination['schedules'] as $schedule)
                    <tr>
                        <td>{{ $schedule['name'] }}</td>
                        <td>{{ $schedule['approval'] }}</td>
                        <td>{{ $schedule['validation'] }}</td>
                        <td>{{ $schedule['registry_number'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if($elimination['observations'] !== [])
            <p class="doc-section">Observaciones recibidas</p>
            <table class="doc-table">
                <thead>
                    <tr>
                        <th style="width: 11%">Fecha</th>
                        <th style="width: 20%">Quién</th>
                        <th>Observación</th>
                        <th style="width: 34%">Respuesta</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($elimination['observations'] as $observation)
                        <tr>
                            <td class="doc-center">{{ $observation['date'] }}</td>
                            <td>{{ $observation['person'] }}</td>
                            <td>{{ $observation['text'] }}</td>
                            <td>{{ $observation['answer'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if($elimination['status'] === 'executed')
            <table class="doc-fields">
                <tr>
                    <td style="width: 40%"><span class="doc-label">Ejecutada</span><span class="doc-value">{{ $elimination['finished_at'] }} · {{ $elimination['finished_by'] }}</span></td>
                    <td><span class="doc-label">Cómo se eliminó</span><span class="doc-value">{{ $elimination['method'] }}</span></td>
                </tr>
            </table>
        @endif

        @include('pdf.document-management.blank-signatures', ['labels' => ['Presidente del Comité Institucional de Gestión y Desempeño', 'Secretario técnico del Comité']])
    </body>
</html>
