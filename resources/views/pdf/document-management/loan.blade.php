{{--
    The slip that stays in the place of a lent file. Who hands it over and who
    takes it sign by hand.

    Parameters: array $loan (ArchiveLoanCatalog::row()).
--}}
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => 'Préstamo de expediente',
            'panel' => ['Préstamo' => $loan['number'], 'Entregado' => substr($loan['delivered_at'], 0, 10) ?: 'Pendiente', 'Devolver el' => $loan['due_on']],
        ])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr>
                <td style="width: 25%"><span class="doc-label">Expediente</span><span class="doc-value">{{ $loan['file'] }}</span></td>
                <td colspan="2"><span class="doc-label">Asunto</span><span class="doc-value">{{ $loan['subject'] }}</span></td>
            </tr>
            <tr>
                <td colspan="2"><span class="doc-label">Serie</span><span class="doc-value">{{ $loan['series'] }}</span></td>
                <td style="width: 35%"><span class="doc-label">Dependencia</span><span class="doc-value">{{ $loan['dependency_name'] }}</span></td>
            </tr>
            <tr>
                <td><span class="doc-label">Documento</span><span class="doc-value">{{ $loan['borrower_identification'] }}</span></td>
                <td><span class="doc-label">Prestado a</span><span class="doc-value">{{ $loan['borrower_name'] }}</span></td>
                <td><span class="doc-label">Folios</span><span class="doc-value">{{ $loan['folios'] }}</span></td>
            </tr>
            <tr>
                <td colspan="3"><span class="doc-label">Motivo</span><span class="doc-value">{{ $loan['reason'] }}</span></td>
            </tr>
            @if($loan['finished_at'] !== '')
                <tr>
                    <td><span class="doc-label">Devuelto</span><span class="doc-value">{{ $loan['finished_at'] }}</span></td>
                    <td><span class="doc-label">Recibido por</span><span class="doc-value">{{ $loan['finished_by'] }}</span></td>
                    <td><span class="doc-label">Nota</span><span class="doc-value">{{ $loan['note'] }}</span></td>
                </tr>
            @endif
        </table>

        @include('pdf.document-management.blank-signatures', ['labels' => ['Entrega', 'Recibe']])
    </body>
</html>
