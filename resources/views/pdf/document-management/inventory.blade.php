{{--
    The documentary inventory (FUID) of a list of files: of an office, of a
    transfer or of an elimination. Who makes, hands over and receives it signs
    by hand.

    Parameters:
    - list<array> $files             rows of ArchiveFileCatalog.
    - string $purpose                what it is made for.
    - array<string, string> $panel   rows of the header, two at most.
--}}
@php
    use App\Office\Services\Mipg\DocumentManagement\InventoryRow;

    $offices = array_unique(array_column($files, 'dependency_name'));
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
        <style>
            @page { size: letter landscape; }
            .doc-table td { font-size: 6.5pt; }
        </style>
    </head>
    <body>
        @include('pdf.document.header', ['title' => 'Inventario documental', 'panel' => [...$panel, 'Expedientes' => count($files)]])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr>
                <td><span class="doc-label">Entidad productora</span><span class="doc-value">{{ \App\Services\Pdf\DocumentIssuer::current()->name }}</span></td>
                <td><span class="doc-label">Oficina productora</span><span class="doc-value">{{ count($offices) === 1 ? reset($offices) : 'Varias dependencias' }}</span></td>
                <td><span class="doc-label">Objeto</span><span class="doc-value">{{ $purpose }}</span></td>
            </tr>
        </table>

        <table class="doc-table">
            <thead>
                <tr>
                    <th style="width: 3%">N°</th>
                    <th style="width: 7%">Expediente</th>
                    <th style="width: 9%">Código</th>
                    <th>Serie, subserie y asunto</th>
                    <th style="width: 7%">Fecha inicial</th>
                    <th style="width: 7%">Fecha final</th>
                    <th style="width: 5%">Caja</th>
                    <th style="width: 5%">Carpeta</th>
                    <th style="width: 5%">Folios</th>
                    <th style="width: 7%">Soporte</th>
                    <th style="width: 16%">Notas</th>
                </tr>
            </thead>
            <tbody>
                @foreach($files as $file)
                    @php $row = InventoryRow::of($file); @endphp
                    <tr>
                        <td class="doc-center">{{ $loop->iteration }}</td>
                        <td class="doc-center">{{ $row->number }}</td>
                        <td>{{ $row->code }}</td>
                        <td>{{ $row->series }}<br>{{ $row->subject }}</td>
                        <td class="doc-center">{{ $row->from }}</td>
                        <td class="doc-center">{{ $row->to }}</td>
                        <td class="doc-center">{{ $row->box }}</td>
                        <td class="doc-center">{{ $row->folder }}</td>
                        <td class="doc-center">{{ $row->folios ?: '' }}</td>
                        <td class="doc-center">{{ $row->support }}</td>
                        <td>{{ $row->notes }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @include('pdf.document-management.blank-signatures', ['labels' => ['Elaborado por', 'Entregado por', 'Recibido por']])
    </body>
</html>
