{{--
    One of the letters of an audit. It says who accepted it in the system and
    when; if nobody did, it is signed by hand.

    Parameters:
    - AuditLetter $letter
    - array $audit    InternalAuditCatalog::summary().
    - string $today   Y-m-d.
--}}
@php
    use App\Office\Services\Mipg\InternalAudit\AuditLetter;

    [$signer, $signedAt] = match ($letter) {
        AuditLetter::Representation => [$audit['representation_signed_by'], $audit['representation_signed_at']],
        default => [$audit['commitment_signed_by'], $audit['commitment_signed_at']],
    };
    $period = $audit['period_from'] || $audit['period_until'] ? 'Del '.($audit['period_from'] ?? '…').' al '.($audit['period_until'] ?? '…') : 'Sin definir';
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.document.styles')
    </head>
    <body>
        @include('pdf.document.header', ['title' => $letter->title(), 'panel' => ['Auditoría' => $audit['number'], 'Fecha' => $signedAt ? substr($signedAt, 0, 10) : $today]])
        @include('pdf.document.footer')

        <table class="doc-fields">
            <tr>
                <td style="width: 50%"><span class="doc-label">Unidad auditada</span><span class="doc-value">{{ $audit['unit_name'] }}</span></td>
                <td><span class="doc-label">Responsable</span><span class="doc-value">{{ $audit['auditee_name'] ?: 'Sin definir' }}</span></td>
            </tr>
            <tr>
                <td><span class="doc-label">Equipo auditor</span><span class="doc-value">{{ $audit['team'] }}</span></td>
                <td><span class="doc-label">Fechas</span><span class="doc-value">Del {{ $audit['starts_on'] }} al {{ $audit['ends_on'] }}</span></td>
            </tr>
            <tr>
                <td><span class="doc-label">Periodo que se examina</span><span class="doc-value">{{ $period }}</span></td>
                <td><span class="doc-label">Reunión de apertura</span><span class="doc-value">{{ $audit['opening_on'] ?? 'Por acordar' }}</span></td>
            </tr>
        </table>

        @if($letter === AuditLetter::Notice)
            <p class="doc-justify">La Oficina de Control Interno informa que, según el Plan Anual de Auditoría aprobado por el Comité Institucional de Coordinación de Control Interno, hará la auditoría «{{ $audit['title'] }}».</p>
            <p class="doc-justify">Le pedimos designar a quien atenderá al equipo auditor y tener disponible la información de la unidad. En la reunión de apertura se presentarán el objetivo, el alcance y el cronograma.</p>
        @elseif($letter === AuditLetter::Commitment)
            <p class="doc-justify">La Oficina de Control Interno se compromete con la unidad auditada a:</p>
            <ul>
                <li>Trabajar con independencia, objetividad y reserva, y limitarse al objetivo y al alcance de esta carta.</li>
                <li>Pedir la información de forma consolidada y con un plazo razonable.</li>
                <li>Comunicar los hallazgos antes del informe final, para que la unidad los conozca y los controvierta.</li>
                <li>Entregar el informe a la unidad, al representante legal y al Comité Institucional de Coordinación de Control Interno.</li>
            </ul>
        @else
            <p class="doc-justify">Como responsable de la unidad auditada, declaro que:</p>
            <ul>
                <li>La información que se entregue al equipo auditor es veraz, completa y oportuna.</li>
                <li>Se informará de cualquier hecho, irregularidad o proceso que pueda afectar el resultado de la auditoría.</li>
                <li>El equipo auditor tendrá acceso a las personas, los sistemas, los registros y los lugares que necesite.</li>
                <li>El diseño y el funcionamiento de los controles son responsabilidad de la unidad.</li>
            </ul>
        @endif

        @foreach(['objective' => 'Objetivo', 'scope' => 'Alcance', 'criteria' => 'Criterios'] as $key => $label)
            @if(filled($audit[$key]))
                <p class="doc-section">{{ $label }}</p>
                <p class="doc-justify">{!! nl2br(e($audit[$key])) !!}</p>
            @endif
        @endforeach

        @if($letter !== AuditLetter::Notice && $signedAt)
            <p class="doc-section">Firma</p>
            <table class="doc-fields">
                <tr><td><span class="doc-label">Aceptada en Ideal 10</span><span class="doc-value">{{ $signer }} · {{ $signedAt }}</span></td></tr>
            </table>
        @else
            @include('pdf.document-management.blank-signatures', ['labels' => [$letter === AuditLetter::Representation ? 'Responsable de la unidad auditada' : 'Jefe de Control Interno']])
        @endif
    </body>
</html>
