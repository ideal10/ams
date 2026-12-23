{{--
    An improvement plan, which its unit and the committee sign by hand.

    Parameters: array $plan (ImprovementPlanCatalog::detail()).
--}}
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
        <style>
            @page { size: letter landscape; }
        </style>
    </head>
    <body>
        @include('pdf.document.header', ['title' => 'Plan de mejoramiento', 'panel' => ['Plan' => $plan['number'], 'Acta' => $plan['approval_record'] ?: 'Proyecto', 'Fecha' => $plan['approved_on'] ?? $plan['formulated_on']]])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr>
                <td style="width: 35%"><span class="doc-label">Proceso o unidad</span><span class="doc-value">{{ $plan['unit_name'] }}</span></td>
                <td style="width: 35%"><span class="doc-label">Responsable</span><span class="doc-value">{{ $plan['responsible_name'] }}</span></td>
                <td><span class="doc-label">Fuente</span><span class="doc-value">{{ $plan['source_label'] }} · {{ $plan['source_reference'] }}</span></td>
            </tr>
        </table>

        <p class="doc-section">Acciones</p>
        @include('pdf.internal-audit.improvement-actions', ['actions' => $plan['actions']])

        @if(filled($plan['opinion']))
            <p class="doc-section">Concepto de Control Interno</p>
            <p class="doc-justify">{!! nl2br(e($plan['opinion'])) !!}</p>
            <p class="doc-small doc-muted">{{ $plan['opinion_by'] }} · {{ $plan['opinion_at'] }}. El concepto no es una aprobación (Ley 87 de 1993, art. 12).</p>
        @endif

        @include('pdf.document-management.blank-signatures', ['labels' => ['Responsable de la unidad', 'Presidente del Comité Institucional de Coordinación de Control Interno']])
    </body>
</html>
