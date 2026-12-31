@php
    use App\Office\Support\Money\MoneyFactory;
    use App\Services\Pdf\DocumentDate;
@endphp

@include('pdf.document.header', [
    'title' => 'Certificado de paz y salvo predial',
    'panel' => [
        'No. Consecutivo' => $clearanceCertificate->consecutive,
        'Fecha de expedición' => DocumentDate::format($clearanceCertificate->created_at),
    ],
])
@include('pdf.document.footer', [
    'document_created_at' => $clearanceCertificate->created_at,
    'document_ip' => $clearanceCertificate->ip,
])

@if($clearanceCertificate->annulled_at)
    <div class="doc-state">anulado</div>
@endif

<main>
    <p class="doc-center doc-bold doc-emphasis" style="font-size: 12pt; line-height: 1.35; margin: 14px 0 16px 0;">
        LA {{ mb_strtoupper($entitySettings->entity) }} DEL<br>
        {{ mb_strtoupper(tenant()->name) }} - {{ mb_strtoupper($entitySettings->department ?? '') }}<br>
        CERTIFICA
    </p>

    <p class="doc-justify" style="font-size: 10pt; line-height: 1.5;">
        Que, el predio identificado con número de cédula catastral
        {{ $property->cadastral_code }}, a nombre de {{ $main_owner?->name }} con número
        de documento {{ $main_owner?->identification_number }}{{ $owners->count() > 1 ? ' y OTROS' : '' }},
        denominado
        {{ $latest_record?->address }}, con una extensión de {{ $latest_record?->hectares }}
        hectáreas, {{ $latest_record?->square_meters }} metros y {{ $latest_record?->built_area }}
        m2 construidos, avalúo de ${{ number_format(MoneyFactory::toWholeUnitDecimalString($latest_record?->appraisal_value ?? MoneyFactory::zero()), 0, ',', '.') }},
        se halla a PAZ Y SALVO con el Tesoro Municipal por concepto de IMPUESTO PREDIAL hasta el
        {{ $clearanceCertificate->valid_until?->locale('es')->isoFormat('D \d\e MMMM \d\e YYYY') }}.
        No se genera cobro por valorización para la vigencia actual ni vigencias anteriores.
    </p>

    @if($clearanceCertificate->cash_receipt_number)
        <p style="font-size: 10pt; margin-top: 8px;">Recibo de Caja No. {{ $clearanceCertificate->cash_receipt_number }}</p>
    @endif

    @if($clearanceCertificate->purpose)
        <div class="doc-note" style="font-size: 9pt;">Válido para: {{ $clearanceCertificate->purpose }}</div>
    @endif

    @if($owners->count() > 1)
        <p class="doc-section">NOTA: El predio No. {{ $property->cadastral_code }} tiene {{ $owners->count() }} propietarios:</p>
        <table class="doc-table">
            <tbody>
                @foreach($owners->reject(fn ($owner) => $owner->is($main_owner))->chunk(3) as $row)
                    <tr>
                        @foreach($row as $owner)
                            <td style="width: 33.33%;">{{ $owner->identification_number }} - {{ $owner->name }}</td>
                        @endforeach
                        @for($empty = $row->count(); $empty < 3; $empty++)
                            <td style="width: 33.33%;"></td>
                        @endfor
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p style="font-size: 10pt; margin-top: 14px;">
        Se expide, a los {{ $clearanceCertificate->created_at?->copy()->setTimezone(config('app.user_timezone'))->locale('es')->isoFormat('D \d\i\a\s \d\e\l \m\e\s \d\e MMMM \d\e YYYY') }}.
    </p>

    @if($signer_name)
        @include('pdf.document.signatures', [
            'signatories' => [['name' => $signer_name, 'position' => $signer_title]],
        ])
    @endif

    @if($processed_by_name)
        <p class="doc-small doc-muted" style="margin-top: 18px;">Procesado por: {{ mb_convert_case($processed_by_name, MB_CASE_TITLE) }}</p>
    @endif
</main>
