{{--
    The label of a folder, or of the box it is in with every file inside, with
    the data of the Acuerdo AGN 001 de 2024 (art. 4.3.1.8) and the number of
    the file as a barcode.

    Parameters:
    - list<array<string, mixed>> $files  rows of ArchiveFileCatalog: one for a folder, those of the place for a box.
    - string $box  The path of the place, '' for the label of a folder.
--}}
@php
    use App\Services\Pdf\DocumentIssuer;
    use Milon\Barcode\Facades\DNS1DFacade;

    $dates = fn (?string $first, ?string $last): string => $first ? "{$first} a {$last}" : '';

    if ($box === '') {
        $file = $files[0];
        $fields = [
            'Sección' => $file['dependency_name'], 'Código' => $file['series_code'], 'Serie / subserie' => $file['series_name'], 'Expediente' => $file['subject'], 'N° de expediente' => $file['number'],
            'Folios' => $file['folios'], 'Fechas extremas' => $dates($file['first_date'], $file['last_date']), 'Caja' => $file['box'], 'Carpeta' => $file['folder'], 'Ubicación' => $file['location'], 'Acceso' => $file['access_label'],
        ];
    } else {
        $firsts = array_filter(array_column($files, 'first_date'));
        $fields = [
            'Ubicación' => $box, 'Dependencias' => implode(', ', array_unique(array_column($files, 'dependency_name'))),
            'Fechas extremas' => $firsts === [] ? '' : $dates(min($firsts), max(array_filter(array_column($files, 'last_date')))), 'Expedientes' => count($files),
        ];
    }
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <style>
            @page { size: letter portrait; margin: 34px; }
            body { margin: 0; color: #1e293b; font-family: Helvetica, Arial, sans-serif; font-size: 9pt; }
            table { width: 490px; border-collapse: collapse; }
            tr { page-break-inside: avoid; }
            td, th { padding: 5px 6px; border: 1px solid #64748b; text-align: left; vertical-align: middle; }
            thead th { background: #d0fae5; font-size: 10pt; text-align: center; text-transform: uppercase; }
            tbody th { width: 120px; font-size: 8pt; }
            .files { margin-top: 8px; }
            .barcode { width: 490px; padding-top: 10px; text-align: center; font-size: 8pt; }
            .barcode img { width: 300px; height: 50px; }
        </style>
    </head>
    <body>
        <table>
            <thead><tr><th colspan="2">{{ DocumentIssuer::current()->name }}</th></tr></thead>
            <tbody>
                @foreach($fields as $label => $value)
                    <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @if($box === '')
            <div class="barcode">
                <img src="data:image/png;base64,{{ DNS1DFacade::getBarcodePNG($file['number'], 'C128', 2, 60, [0, 0, 0], false) }}" alt="">
                <div>{{ $file['number'] }}</div>
            </div>
        @else
            <table class="files">
                <tbody>
                    @foreach($files as $file)
                        <tr><th>{{ $file['number'] }}</th><td>{{ $file['series_code'] }} {{ $file['subject'] }}{{ $file['folder'] === '' ? '' : " (carpeta {$file['folder']})" }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </body>
</html>
