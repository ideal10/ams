{{--
    The control sheet of a file, with the folios of its paper documents, or the
    index of the electronic ones (Acuerdo AGN 001 de 2024, arts. 4.3.1.8 and
    4.3.2.3). In a hybrid file each one names the documents of the other
    (art. 4.3.3.1).

    Parameters: array $file (ArchiveFileCatalog::detail()), bool $isIndex.
--}}
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
        <style>
            @page { size: letter landscape; }
            .dm-reference td { color: #64748b; font-style: italic; }
            .dm-hash { font-size: 5.5pt !important; word-wrap: break-word; }
        </style>
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => $isIndex ? 'Índice electrónico' : 'Hoja de control',
            'panel' => ['Expediente' => $file['number'], 'Apertura' => $file['opened_on'], 'Cierre' => $file['closed_on'] ?? 'Abierto'],
        ])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr>
                <td><span class="doc-label">Dependencia</span><span class="doc-value">{{ $file['dependency_name'] }}</span></td>
                <td><span class="doc-label">Serie</span><span class="doc-value">{{ $file['series_code'] }} {{ $file['series_name'] }}</span></td>
                <td><span class="doc-label">Expediente</span><span class="doc-value">{{ $file['subject'] }}</span></td>
            </tr>
        </table>

        <table class="doc-table">
            <thead>
                <tr>
                    @if($isIndex)
                        <th style="width: 4%">Orden</th>
                        <th>Documento</th>
                        <th style="width: 15%">Tipo documental</th>
                        <th style="width: 7%">Fecha</th>
                        <th style="width: 10%">Incorporado</th>
                        <th style="width: 11%">Formato</th>
                        <th style="width: 7%">Bytes</th>
                        <th style="width: 21%">Huella SHA-256</th>
                    @else
                        <th style="width: 6%">Orden</th>
                        <th style="width: 9%">Fecha</th>
                        <th style="width: 25%">Tipo documental</th>
                        <th>Documento</th>
                        <th style="width: 9%">Folios</th>
                        <th style="width: 13%">Soporte</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach($file['documents'] as $document)
                    @continue($document['withdrawn_reason'] !== '')
                    @php $isElectronic = $document['support'] === 'electronic'; @endphp
                    <tr @class(['dm-reference' => $isElectronic !== $isIndex])>
                        <td class="doc-center">{{ $document['position'] }}</td>
                        @if($isIndex)
                            <td>{{ $document['name'] }}</td>
                            <td>{{ $document['type'] }}</td>
                            <td class="doc-center">{{ $document['date'] }}</td>
                            <td class="doc-center">{{ $document['registered_at'] }}</td>
                            <td>{{ $isElectronic ? $document['mime_type'] : 'En papel' }}</td>
                            <td class="doc-right">{{ $isElectronic ? $document['size'] : '' }}</td>
                            <td class="dm-hash">{!! $isElectronic ? implode('<br>', str_split($document['sha256'], 32)) : e("Folios {$document['folio_range']} de la hoja de control") !!}</td>
                        @else
                            <td class="doc-center">{{ $document['date'] }}</td>
                            <td>{{ $document['type'] }}</td>
                            <td>{{ $document['name'] }}</td>
                            <td class="doc-center">{{ $document['folio_range'] }}</td>
                            <td class="doc-center">{{ $isElectronic ? 'Ver índice electrónico' : 'Papel' }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if($isIndex)
            <p class="doc-small">{{ $file['index_hash'] === '' ? 'El expediente está abierto: el índice puede cambiar hasta su cierre.' : "Índice cerrado el {$file['closed_on']}. Huella del índice: {$file['index_hash']}" }}</p>
        @endif

        @include('pdf.document-management.blank-signatures', ['labels' => ['Firma']])
    </body>
</html>
