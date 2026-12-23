{{-- The actions of an improvement plan. Parameters: list<array> $actions (ImprovementPlanCatalog::action()). --}}
<table class="doc-table">
    <thead>
        <tr>
            <th style="width: 4%">N°</th>
            <th style="width: 17%">Hallazgo</th>
            <th style="width: 15%">Causa raíz</th>
            <th>Acción</th>
            <th style="width: 15%">Meta e indicador</th>
            <th style="width: 12%">Responsable</th>
            <th style="width: 9%">Fechas</th>
            <th style="width: 10%">Estado</th>
        </tr>
    </thead>
    <tbody>
        @foreach($actions as $action)
            <tr>
                <td class="doc-center">{{ $action['number'] }}</td>
                <td>@if($action['finding_code'] !== '')<strong>{{ $action['finding_code'] }}</strong> @endif{{ $action['finding_description'] }}@if($action['risk'] !== '')<br><span class="doc-small doc-muted">Riesgo: {{ $action['risk'] }}</span>@endif</td>
                <td>{{ $action['cause'] }}</td>
                <td>{{ $action['action'] }}<br><span class="doc-small doc-muted">{{ $action['kind_label'] }}@if($action['long_term_reason'] !== '') · Plazo: {{ $action['long_term_reason'] }}@endif</span></td>
                <td>{{ $action['goal'] }}<br><span class="doc-small doc-muted">{{ $action['indicator'] }}</span></td>
                <td>{{ $action['responsible_name'] }}</td>
                <td class="doc-center">{{ $action['starts_on'] }}<br>{{ $action['ends_on'] }}</td>
                <td class="doc-center">{{ $action['status_label'] }}@if($action['effectiveness'] !== null)<br>{{ $action['effectiveness'] }} %@endif</td>
            </tr>
        @endforeach
    </tbody>
</table>
