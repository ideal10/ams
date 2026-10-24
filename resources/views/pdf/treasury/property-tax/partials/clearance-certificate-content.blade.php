@php
    use App\Private\Support\Money\MoneyFactory;
@endphp

@include('pdf.treasury.partials.tenant-footer', [
    'document_created_at' => $clearanceCertificate->created_at,
    'document_ip' => $clearanceCertificate->ip,
])

@if($clearanceCertificate->deleted_at)
    <div class="state">anulado</div>
@endif

<main>
    @include('pdf.treasury.partials.tenant-header', [
        'number_label' => 'No. Consecutivo',
        'number_value' => $clearanceCertificate->consecutive,
        'date_label' => 'Fecha de expedición',
        'date_value' => $clearanceCertificate->created_at?->copy()->setTimezone('America/Bogota')->format('d/m/Y'),
    ])

    <table class="border-none">
        <tr>
            <td class="border-none text-center">
                <h2>
                    LA {{ mb_strtoupper(tenant()->entity) }} DEL<br>
                    {{ mb_strtoupper(tenant()->name) }} - {{ mb_strtoupper(tenant()->department ?? '') }} <br> CERTIFICA
                </h2>
            </td>
        </tr>
        <tr>
            <td class="border-none">
                <p class="fs-2" style="text-align: justify; text-align-last: justify;">
                    Que, el predio identificado con número de cédula catastral
                    {{ $property->cadastral_code }}, a nombre de {{ $main_owner?->name }} con número
                    de documento {{ $main_owner?->identification_number }}
                    @if($owners->count() > 1) y OTROS @endif,
                    denominado
                    {{ $latest_record?->address }}, con una extensión de {{ $latest_record?->hectares }}
                    hectáreas, {{ $latest_record?->square_meters }} metros y {{ $latest_record?->built_area }}
                    m2 construidos, avalúo de ${{ number_format(MoneyFactory::toWholeUnitDecimalString($latest_record?->appraisal_value ?? MoneyFactory::zero()), 0, ',', '.') }},
                    se halla a PAZ Y SALVO con el Tesoro Municipal por concepto de IMPUESTO PREDIAL hasta el
                    {{ $clearanceCertificate->valid_until?->locale('es')->isoFormat('D \d\e MMMM \d\e YYYY') }}.
                    No se genera cobro por valorización para la vigencia actual ni vigencias anteriores.
                </p>
                @if($clearanceCertificate->cash_receipt_number)
                    <p class="fs-2">Recibo de Caja No. {{ $clearanceCertificate->cash_receipt_number }}</p>
                @endif

                @if($clearanceCertificate->purpose)
                    <p class="fs-2">Válido para: {{ $clearanceCertificate->purpose }}</p>
                @endif

                @if($owners->count() > 1)
                    <p class="fs-2">NOTA: El predio No. {{ $property->cadastral_code }} tiene {{ $owners->count() }} propietarios:</p>
                    <table class="border-none w100">
                        @foreach($owners->reject(fn ($owner) => $owner->is($main_owner))->chunk(3) as $row)
                            <tr>
                                @foreach($row as $owner)
                                    <td class="border-none w33 fs-1">{{ $owner->identification_number }} - {{ $owner->name }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                @endif
            </td>
        </tr>
        <tr><td class="border-none"></td></tr>
        <tr>
            <td class="border-none fs-2">
                Se expide, a los {{ $clearanceCertificate->created_at?->setTimezone('America/Bogota')->locale('es')->isoFormat('D \d\i\a\s \d\e\l \m\e\s \d\e MMMM \d\e YYYY') }}.
            </td>
        </tr>
        <tr><td class="border-none"></td></tr>
        <tr><td class="border-none"></td></tr>
        <tr><td class="border-none"></td></tr>
        @if($signer_name)
            <tr>
                <td class="border-none text-center fw-bold fs-2">
                    <p>{{ mb_strtoupper($signer_name) }}</p>
                    <p>{{ mb_strtoupper($signer_title ?? '') }}</p>
                </td>
            </tr>
        @endif
        @if($processed_by_name)
            <tr>
                <td class="border-none fs-1">
                    <p>Procesado por: {{ mb_convert_case($processed_by_name, MB_CASE_TITLE) }}</p>
                </td>
            </tr>
        @endif
    </table>
</main>
