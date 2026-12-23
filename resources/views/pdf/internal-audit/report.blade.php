{{--
    The report of an audit, executive or detailed, with what the table 25 of
    the guide of Función Pública (v5) asks of each one.

    Parameters:
    - array $report     AuditReportContent::of().
    - bool $isDetailed
--}}
@php
    $audit = $report['audit'];
    $texts = fn (string $title, ?string $text): array => ['title' => $title, 'text' => trim((string) $text)];
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', [
            'title' => $isDetailed ? 'Informe detallado de auditoría' : 'Informe ejecutivo de auditoría',
            'panel' => ['Auditoría' => $audit['number'], 'Versión' => $report['version'], 'Fecha' => $report['issued_on'] ?? 'Borrador'],
        ])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr>
                <td style="width: 50%"><span class="doc-label">Auditoría</span><span class="doc-value">{{ $audit['title'] }}</span></td>
                <td><span class="doc-label">Unidad auditada</span><span class="doc-value">{{ $audit['unit_name'] }}</span></td>
            </tr>
            <tr>
                <td><span class="doc-label">Responsable</span><span class="doc-value">{{ $audit['auditee_name'] }}</span></td>
                <td><span class="doc-label">Equipo auditor</span><span class="doc-value">{{ $audit['team'] }}</span></td>
            </tr>
            <tr>
                <td><span class="doc-label">Periodo examinado</span><span class="doc-value">{{ $audit['period_from'] ? "Del {$audit['period_from']} al ".($audit['period_until'] ?? '…') : 'Sin definir' }}</span></td>
                <td><span class="doc-label">Destinatarios</span><span class="doc-value">{{ $report['recipients'] }}</span></td>
            </tr>
        </table>

        @if($report['correction_reason'] !== '')
            <p class="doc-justify"><strong>Esta versión reemplaza la anterior:</strong> {{ $report['correction_reason'] }}</p>
        @endif

        @foreach([
            $texts('Objetivo', $audit['objective']),
            $texts('Alcance', $audit['scope']),
            $texts('Limitación al alcance', $audit['scope_limitation']),
            ...($isDetailed ? [$texts('Criterios', $audit['criteria']), $texts('Fortalezas', $report['strengths'])] : []),
        ] as $part)
            @if($part['text'] !== '')
                <p class="doc-section">{{ $part['title'] }}</p>
                <p class="doc-justify">{!! nl2br(e($part['text'])) !!}</p>
            @endif
        @endforeach

        @if($report['risks'] !== [])
            <p class="doc-section">Riesgos de la unidad</p>
            <table class="doc-table">
                <thead><tr><th style="width: 6%">N°</th><th>Riesgo</th><th style="width: 12%">Nivel</th>@if($isDetailed)<th style="width: 32%">Control</th><th style="width: 12%">Diseño del control</th>@endif</tr></thead>
                <tbody>
                    @foreach($report['risks'] as $risk)
                        <tr>
                            <td class="doc-center">{{ $risk['number'] }}</td>
                            <td>{{ $risk['description'] }}</td>
                            <td class="doc-center">{{ $risk['level'] }}</td>
                            @if($isDetailed)
                                <td>{{ $risk['control'] ?: 'Sin control' }}</td>
                                <td class="doc-center">{{ $risk['control'] === '' ? '' : "{$risk['design_rating']} de 100" }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="doc-section">Hallazgos</p>
        @forelse($report['findings'] as $finding)
            <table class="doc-fields">
                <tr><td><strong>{{ $finding['number'] }}. {{ $finding['title'] }}</strong>@if($isDetailed) · Criticidad {{ mb_strtolower($finding['criticality']) }}@endif</td></tr>
                @foreach($isDetailed
                    ? ['criterion' => 'Criterio', 'condition' => 'Condición', 'cause' => 'Causa', 'effect' => 'Impacto', 'response' => 'Respuesta del auditado', 'recommendation' => 'Recomendación']
                    : ['summary' => 'Resumen', 'cause' => 'Causa', 'effect' => 'Impacto', 'recommendation' => 'Recomendación'] as $key => $label)
                    @if($finding[$key] !== '')
                        <tr><td><span class="doc-label">{{ $label }}</span><span class="doc-value">{!! nl2br(e($finding[$key])) !!}</span></td></tr>
                    @endif
                @endforeach
            </table>
        @empty
            <p class="doc-justify">La auditoría no encontró hallazgos.</p>
        @endforelse

        @if(filled($report['benefit']))
            <p class="doc-section">Beneficio de la auditoría</p>
            <p class="doc-justify">{!! nl2br(e($report['benefit'])) !!}</p>
        @endif

        <p class="doc-section">Conclusión</p>
        <p class="doc-justify"><strong>{{ $report['result'] ?: 'Sin definir' }}.</strong> {!! nl2br(e((string) $report['conclusion'])) !!}</p>

        @if($report['findings'] !== [])
            @if($report['plan'] === null || $report['without_plan_reason'] !== '')
                <p class="doc-section">Plan de mejoramiento</p>
                <p class="doc-justify">{{ $report['without_plan_reason'] ?: 'Pendiente de formular.' }}</p>
            @endif
            @if($isDetailed && $report['plan'] !== null && $report['plan']['actions'] !== [])
                <p class="doc-section">Plan de mejoramiento {{ $report['plan']['number'] }}</p>
                @include('pdf.internal-audit.improvement-actions', ['actions' => $report['plan']['actions']])
            @endif
        @endif

        @if($report['issued_on'])
            <p class="doc-small doc-muted">Emitido en Ideal 10 por {{ $report['issued_by'] }} el {{ $report['issued_on'] }}.</p>
        @endif
        @include('pdf.document-management.blank-signatures', ['labels' => ['Jefe de Control Interno']])
    </body>
</html>
