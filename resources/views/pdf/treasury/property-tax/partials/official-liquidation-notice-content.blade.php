{{--
    v0.1 factura_predial_masiva resolution body: official assessment act
    ("Acto de Liquidación Oficial") for one invoice of a mass generation.

    Parameters:
    - \App\Private\Models\Treasury\PropertyTax\Invoice $invoice
    - \App\Private\Models\Treasury\Property $property
    - array{art_predial: string|null, art_notificacion: string|null, treasurer_name: string|null} $financiero
--}}
@php
    use App\Private\Support\Money\MoneyFactory;
    use Illuminate\Support\Number;

    $noticeAssessments = $invoice->assessments->sortByDesc('fiscal_year')->values();

    $noticeDate = $invoice->created_at ?? now();
    $noticeFormalDate = 'a los '.Number::spell($noticeDate->day, locale: 'es')
        .' ('.$noticeDate->day.') días de '.$noticeDate->locale('es')->translatedFormat('F')
        .' del ('.$noticeDate->year.')';
    $noticeLatestRecord = $property->latest_record;
    $noticeMainOwner = $property->latest_main_owner;
    $noticeZone = str_starts_with($property->cadastral_code ?? '', '00') ? 'Rural' : 'Urbana';

    $noticeImagePath = '';

    if (strstr((string) tenant()->imagen, 'tenants')) {
        $noticeImagePath = url('storage/'.tenant()->imagen);
    } elseif (tenant()->imagen) {
        $noticeImagePath = 'data:image/png;base64,'.tenant()->imagen;
    }
@endphp
<div>
    <table>
        <tr>
            <td rowspan="3" class="w33">
                <div style="display: block; margin-left: auto; margin-right: auto; font-size: 16px; text-align: center;">
                    @if($noticeImagePath)
                        <img src="{{ $noticeImagePath }}" height="80" width="80" alt="">
                    @endif
                </div>
            </td>
            <td rowspan="3" class="w33 text-center">
                <p class="fs-2">{{ tenant()->name }}</p>
                <p>NIT: {{ tenant()->identification_number }}</p>
                <p>{{ tenant()->entity }}</p>
            </td>
            <td class="w-1/4 fs-2 text-center">Código</td>
            <td class="text-center">A4CU-110</td>
        </tr>
        <tr>
            <td class="w-1/4 fs-2 text-center">Actualización:</td>
            <td class="text-center">27/03/2016</td>
        </tr>
        <tr>
            <td class="w-1/4 fs-2 text-center">Versión</td>
            <td class="text-center">03</td>
        </tr>
    </table>
    <table class="border-none">
        <tr>
            <td colspan="10" class="border-none fw-bold text-center fs-2">Factura No. {{ $invoice->consecutive }} - {{ $noticeDate->year }}</td>
        </tr>
        <tr>
            <td colspan="10" class="border-none fw-bold text-center fs-2">DETERMINACIÓN DEL IMPUESTO PREDIAL UNIFICADO - ACTO DE LIQUIDACIÓN OFICIAL SECRETARÍA DE HACIENDA {{ mb_strtoupper(tenant()->name) }}</td>
        </tr>
        <tr>
            <td colspan="10" class="border-none">
                <p>
                    La Secretaría de Hacienda del {{ tenant()->name }}, en uso de sus facultades legales y especialmente las conferidas en el Art.66 Ley 383 de 1997; Art.59 Ley 788 de 2002; {{ $financiero['art_predial'] }} Estatuto Tributario Municipal profiere el presente acto de liquidación del Impuesto Predial Unificado, tasas y sobretasas, con relación al predio identificado con cedula catastral No.{{ $property->cadastral_code }} denominado y/o ubicado en {{ $noticeLatestRecord?->address }} zona {{ $noticeZone }}, del {{ tenant()->name }} , y con cargo al contribuyente {{ $noticeMainOwner?->name }} identificado con la C.C./Nit. No. {{ $noticeMainOwner?->identification_number }}, y/o actual propietario o poseedor del predio referido, deuda que equivale a la suma de  (${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->amount), 0) }}), discriminados en los siguientes periodos gravables y conceptos que permiten calcular el monto de la obligación, así:
                </p>
            </td>
        </tr>
    </table>
    <table>
        <tr>
            <td colspan="3">
                <p class="fs-1 vertical-top fw-bold">Referencia Catastral</p>
                <p class="fs-1">{{ $property->cadastral_code }}</p>
            </td>
            <td colspan="3">
                <p class="fs-1 vertical-top fw-bold">Dirección</p>
                <p class="fs-1">{{ $noticeLatestRecord?->address }}</p>
            </td>
        </tr>
        <tr>
            <td>
                <p class="fs-1 vertical-top fw-bold">Nombres y apellidos</p>
                <p class="fs-1">{{ $noticeMainOwner?->name }}</p>
            </td>
            <td colspan="2">
                <p class="fs-1 vertical-top fw-bold">Identificación</p>
                <p class="fs-1">{{ $noticeMainOwner?->identification_number }}</p>
            </td>
            <td>
                <p class="fs-1 vertical-top fw-bold">Área del terreno </p>
                <p class="fs-1">{{ $noticeLatestRecord?->hectares ?? 0 }} Ha - {{ $noticeLatestRecord?->square_meters ?? 0 }} m2</p>
            </td>
            <td colspan="2">
                <p class="fs-1 vertical-top fw-bold">Área construida</p>
                <p class="fs-1">{{ $noticeLatestRecord?->built_area ?? 0 }} m2</p>
            </td>
        </tr>
    </table>
</div>
<table class="border-none body-table">
    <tr class="bg-primary p-1">
        <th class="fs-0">Vigencia</th>
        <th class="fs-0">Avaluo</th>
        <th class="fs-0">Tasa</th>
        <td class="fs-0">Predial</td>
        <td class="fs-0">Interes</td>
        <td class="fs-0">Bomberil</td>
        <td class="fs-0">Interes</td>
        <td class="fs-0">Ambiental</td>
        <td class="fs-0">Interes</td>
        <td class="fs-0">Descuentos</td>
        <td class="fs-0">Total</td>
    </tr>
    <tbody>
        @foreach($noticeAssessments as $assessment)
            @php
                $propertyDetail = $assessment->property_detail;
                $fireDetail = $assessment->fire_department_detail;
                $environmentalDetail = $assessment->environmental_detail;

                // v0.1 grouped every discount into a single "Descuentos" column.
                $rowDiscounts = ($propertyDetail?->incentive_discount ?? MoneyFactory::zero())
                    ->add($propertyDetail?->interest_discount ?? MoneyFactory::zero())
                    ->add($fireDetail?->interest_discount ?? MoneyFactory::zero())
                    ->add($environmentalDetail?->interest_discount ?? MoneyFactory::zero());
            @endphp
            <tr>
                <td class="fs-s-1">{{ $assessment->fiscal_year }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($assessment->record?->appraisal_value ?? MoneyFactory::zero()), 0, ',', '.') }} </td>
                <td class="fs-s-1">{{ \App\Private\Support\Treasury\PropertyTax\PropertyRateDisplay::forDetail($propertyDetail, $assessment->record) }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($propertyDetail?->net_amount ?? MoneyFactory::zero()), 0, ',', '.') }} </td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($propertyDetail?->interest ?? MoneyFactory::zero()), 0, ',', '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($fireDetail?->net_amount ?? MoneyFactory::zero()), 0, ',', '.') }}  </td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($fireDetail?->interest ?? MoneyFactory::zero()), 0, ',', '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($environmentalDetail?->net_amount ?? MoneyFactory::zero()), 0, ',', '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($environmentalDetail?->interest ?? MoneyFactory::zero()), 0, ',', '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($rowDiscounts), 0, ',', '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($assessment->total), 0, ',', '.') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<table class="border-none">
    <tr>
        <td colspan="10" class="border-none fw-bold text-center fs-2">RECURSOS</td>
    </tr>
    <tr>
        <td colspan="10" class="border-none">
            <p>
                Contra la presente Liquidación Oficial procede el Recurso de Reconsideración, el cual deberá interponerse ante el Alcalde Municipal, dentro de los dos (2) meses siguientes a la notificación del presente acto, en virtud de los {{ $financiero['art_notificacion'] }} Una vez en firme el presente acto administrativo presta merito ejecutivo.
            </p>
        </td>
    </tr>
    <tr>
        <td colspan="10" class="border-none fw-bold text-center fs-2">CONSTANCIA DE NOTIFICACIÓN</td>
    </tr>
    <tr>
        <td colspan="10" class="border-none">
            <p>
                La notificación de la factura se realizará mediante inserción en la página web de la Alcaldía del {{ tenant()->entity }} {{ tenant()->website }} y, simultáneamente con la publicación en medios físicos en el registro, cartelera o lugar visible de la Secretaría de Hacienda de la Alcaldía conforme al artículo No.354 Ley 1819 de 2016.
            </p>
        </td>
    </tr>
    <tr>
        <td colspan="10" class="border-none">
            <p>
                Los intereses de mora se liquidarán hasta el momento del pago total, calculados de conformidad con las normas legales vigentes.
            </p>
        </td>
    </tr>
    <tr>
        <td colspan="10" class="border-none">
            <p>
                De conformidad con el Decreto 2150 de 1995, la firma mecánica aquí plasmada tiene validez para todos los efectos legales.
            </p>
        </td>
    </tr>
    <tr>
        <td colspan="10" class="border-none">
            <p>
                Dada en el {{ tenant()->entity }} {{ $noticeFormalDate }}
            </p>
        </td>
    </tr>
</table>

<table class="border-none">
    <tr>
        <td colspan="10" class="border-none fw-bold text-center fs-2">NOTIFÍQUESE Y CÚMPLASE</td>
    </tr>
    <tr>
        <td colspan="7" class="border-none"></td>
        <td class="border-none">
            <div class="relative m-0 p-0">
                @if(tenant()->firma)
                    <div class="flex justify-center m-0 p-0">
                        <img src="data:image/png;base64,{{ tenant()->firma }}" height="80" width="200" alt="">
                    </div>
                @endif
                <div class="fw-bold fs-2">
                    {{ $financiero['treasurer_name'] }}
                    <br>
                    SECRETARÍA DE HACIENDA
                </div>
            </div>
        </td>
    </tr>
</table>
