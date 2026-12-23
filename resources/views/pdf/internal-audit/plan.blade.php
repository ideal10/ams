{{--
    The annual audit plan (Decreto 1083 de 2015, art. 2.2.21.4.8). The
    president of the committee and the head of internal control sign by hand.

    Parameters: array $plan (AuditPlanCatalog::detail()).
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
        @include('pdf.document.header', [
            'title' => 'Plan Anual de Auditoría',
            'panel' => ['Vigencia' => $plan['year'], 'Acta' => $plan['approval_record'] ?: 'Proyecto', 'Fecha' => $plan['approved_on'] ?? 'Pendiente'],
        ])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr><td><span class="doc-label">Objetivo</span><span class="doc-value">{{ $plan['objective'] }}</span></td></tr>
            <tr><td><span class="doc-label">Alcance</span><span class="doc-value">{{ $plan['scope'] }}</span></td></tr>
        </table>

        <p class="doc-section">Actividades</p>
        <table class="doc-table">
            <thead>
                <tr>
                    <th style="width: 4%">N°</th>
                    <th style="width: 15%">Tipo</th>
                    <th>Actividad</th>
                    <th style="width: 18%">Responsable</th>
                    <th style="width: 9%">Inicio</th>
                    <th style="width: 9%">Fin</th>
                    <th style="width: 8%">Días de auditor</th>
                    <th style="width: 10%">Estado</th>
                </tr>
            </thead>
            <tbody>
                @foreach($plan['activities'] as $activity)
                    <tr>
                        <td class="doc-center">{{ $activity['number'] }}</td>
                        <td>{{ $activity['kind_label'] }}</td>
                        <td>{{ $activity['name'] }}@if($activity['change_reason'] !== '')<br><span class="doc-small doc-muted">Cambio: {{ $activity['change_reason'] }} ({{ $activity['is_change_pending'] ? 'pendiente del Comité' : "acta {$activity['change_record']}" }})</span>@endif</td>
                        <td>{{ $activity['responsible'] }}</td>
                        <td class="doc-center">{{ $activity['starts_on'] }}</td>
                        <td class="doc-center">{{ $activity['ends_on'] }}</td>
                        <td class="doc-center">{{ $activity['auditor_days'] ?: '' }}</td>
                        <td class="doc-center">{{ $activity['state_label'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="doc-section">Capacidad</p>
        <table class="doc-fields">
            <tr>
                <td><span class="doc-label">Auditores</span><span class="doc-value">{{ $plan['auditors'] }}</span></td>
                <td><span class="doc-label">Días disponibles</span><span class="doc-value">{{ $plan['capacity']['available'] }}</span></td>
                <td><span class="doc-label">Días que pide el plan</span><span class="doc-value">{{ $plan['capacity']['needed'] }}</span></td>
                <td><span class="doc-label">Diferencia</span><span class="doc-value">{{ $plan['capacity']['balance'] }}</span></td>
            </tr>
            @if($plan['deficit_note'] !== '')
                <tr><td colspan="4"><span class="doc-label">Lo que no se alcanza a cubrir</span><span class="doc-value">{{ $plan['deficit_note'] }}</span></td></tr>
            @endif
        </table>

        <p class="doc-section">Priorización del universo de auditoría</p>
        <table class="doc-table">
            <thead>
                <tr>
                    <th>Unidad auditable</th>
                    @foreach($plan['criteria'] as $criterion)
                        <th style="width: {{ (int) (48 / count($plan['criteria'])) }}%">{{ $criterion['name'] }} ({{ $criterion['weight'] }} %)</th>
                    @endforeach
                    <th style="width: 7%">Total</th>
                    <th style="width: 9%">Criticidad</th>
                    <th style="width: 9%">Última auditoría</th>
                </tr>
            </thead>
            <tbody>
                @foreach($plan['ratings'] as $rating)
                    <tr>
                        <td>{{ $rating['name'] }}@if($rating['legal_basis'] !== '')<br><span class="doc-small doc-muted">Obligatoria: {{ $rating['legal_basis'] }}</span>@endif</td>
                        @foreach($plan['criteria'] as $criterion)
                            <td class="doc-center">{{ ((array) $rating['scores'])[$criterion['key']] ?? '' }}</td>
                        @endforeach
                        <td class="doc-center">{{ $rating['criticality'] }}</td>
                        <td class="doc-center">{{ $rating['level_label'] }}</td>
                        <td class="doc-center">{{ $rating['last_audited_on'] ?? 'Nunca' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @include('pdf.document-management.blank-signatures', ['labels' => ['Presidente del Comité Institucional de Coordinación de Control Interno', 'Jefe de Control Interno']])
    </body>
</html>
