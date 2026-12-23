@php
    use App\Office\Enums\Mipg\DocumentManagement\FinalDisposition;

    $act = fn (?string $act, $date): string => trim($act.' '.$date?->format('Y-m-d')) ?: '—';
    $columns = $isChart ? 5 : 9;
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
        <style>
            @page { size: letter landscape; }
            .dm-group td { background: #d0fae5 !important; color: #006045; font-weight: bold; }
        </style>
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => $isChart ? 'Cuadro de Clasificación Documental' : 'Tabla de Retención Documental',
            'panel' => ['Versión' => $schedule->number, 'Estado' => $schedule->status->label(), 'Vigente desde' => $schedule->effective_from?->format('Y-m-d') ?? '—'],
        ])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr>
                <td><span class="doc-label">Versión</span><span class="doc-value">{{ $schedule->name }}</span></td>
                <td><span class="doc-label">Aprobación</span><span class="doc-value">{{ $act($schedule->approval_act, $schedule->approval_date) }}</span></td>
                <td><span class="doc-label">Convalidación</span><span class="doc-value">{{ $act($schedule->validation_act, $schedule->validation_date) }}</span></td>
                @unless($isChart)
                    <td><span class="doc-label">Disposición final</span><span class="doc-value">CT: conservación total · S: selección · E: eliminación</span></td>
                @endunless
            </tr>
        </table>

        <table class="doc-table">
            <thead>
                <tr>
                    @if($isChart)
                        <th style="width: 13%">Código</th>
                        <th style="width: 9%">Código serie</th>
                        <th style="width: 33%">Serie</th>
                        <th style="width: 9%">Código subserie</th>
                        <th>Subserie</th>
                    @else
                        <th style="width: 9%">Código</th>
                        <th style="width: 29%">Serie, subserie y tipos documentales</th>
                        <th style="width: 7%">Soporte</th>
                        <th style="width: 5%">Años gestión</th>
                        <th style="width: 5%">Años central</th>
                        <th style="width: 3%">CT</th>
                        <th style="width: 3%">S</th>
                        <th style="width: 3%">E</th>
                        <th>Procedimiento</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach($groups as $group)
                    <tr class="dm-group"><td colspan="{{ $columns }}">{{ $group->first()->office_code }} - {{ $group->first()->dependency_name }}</td></tr>
                    @foreach($group as $series)
                        <tr>
                            <td class="doc-center">{{ $series->fullCode() }}</td>
                            @if($isChart)
                                <td class="doc-center">{{ $series->series_code }}</td>
                                <td>{{ $series->series_name }}</td>
                                <td class="doc-center">{{ $series->subseries_code }}</td>
                                <td>{{ $series->subseries_name }}</td>
                            @else
                                <td>{{ $series->fullName() }}@foreach($series->documentTypes as $type)<br>&nbsp;&nbsp;&nbsp;- {{ $type->name }}@endforeach</td>
                                <td class="doc-center">{{ $series->support->label() }}</td>
                                <td class="doc-center">{{ $series->management_years }}</td>
                                <td class="doc-center">{{ $series->central_years }}</td>
                                @foreach(FinalDisposition::cases() as $option)
                                    <td class="doc-center">{{ $series->disposition === $option ? 'X' : '' }}</td>
                                @endforeach
                                <td>{!! nl2br(e($series->procedure)) !!}</td>
                            @endif
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        @include('pdf.document-management.blank-signatures', ['labels' => ['Firma']])
    </body>
</html>
