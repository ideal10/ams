@php
    use App\Private\Helpers\Treasury\SpanishNumberToWords;

    $isWord = $is_word ?? false;

    $assessments = $notice->assessments->sortByDesc('fiscal_year')->values();

    $grandTotal = (float) $notice->amount + (float) ($notice->prior_years_amount ?? 0);
    $debtInWords = SpanishNumberToWords::spellPesos($grandTotal);
    $formalDate = SpanishNumberToWords::formalDate($notice->notice_date);
    $noticeYear = $notice->notice_date->year;

    $tenantImagePath = '';

    if (strstr((string) tenant()->imagen, 'tenants')) {
        $tenantImagePath = url('storage/'.tenant()->imagen);
    } elseif (tenant()->imagen) {
        $tenantImagePath = 'data:image/png;base64,'.tenant()->imagen;
    }

    $zone = str_starts_with($property->cadastral_code ?? '', '00') ? 'Rural' : 'Urbana';
    $financiero = $financiero ?? ['art_predial' => null, 'art_notificacion' => null, 'treasurer_name' => null];
@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        @include('pdf.treasury.partials.styles')
        <style type="text/css">
            /* factura_persuasiva-specific v0.1 values */
            p {
                text-align: justify;
            }
            .page-num::before {
                content: none;
            }
        </style>
    </head>
    <body>
        @unless($isWord)
            @include('pdf.treasury.property-tax.partials.persuasive-notice-footer')
        @endunless

        @if($notice->deleted_at)
            <div class="state">anulado</div>
        @endif

        <main>
            <div>
                <table>
                    <tr>
                        <td rowspan="3" class="w33">
                            <div style="display: block; margin-left: auto; margin-right: auto; font-size: 16px; text-align: center;">
                                @if($tenantImagePath)
                                    <img src="{{ $tenantImagePath }}" height="80" width="80" alt="">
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
                        <td colspan="10" class="border-none fw-bold text-center fs-2">Factura No. {{ $notice->consecutive }} - {{ $noticeYear }}</td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none fw-bold text-center fs-2">DETERMINACIÓN Y/O LIQUIDACIÓN DEL IMPUESTO PREDIAL UNIFICADO Y SUS SOBRETASAS A TRAVÉS DEL SISTEMA DE FACTURACIÓN {{ mb_strtoupper(tenant()->name) }}</td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none">
                            <p>
                                La Secretaría de Hacienda del {{ tenant()->name }}, en uso de sus facultades legales y reglamentarias, especialmente las conferidas en el Art.66 Ley 383 de 1997; Art.59 Ley 788 de 2002; articulo 69 de la ley 1111 del 2006, modificado por el artículo 58 de la ley 1430 del 2010, posteriormente modificada por el artículo 354 de la ley 1819 del 2016 y {{ $financiero['art_predial'] }} profiere el presente acto administrativo de determinación y liquidación del Impuesto Predial Unificado, tasas y sobretasas, a través del sistema de facturación con relación al predio identificado con cedula catastral No.{{ $property->cadastral_code }} denominado y/o ubicado en {{ $latest_record?->address }} zona {{ $zone }}, del {{ tenant()->name }} , y con cargo al contribuyente {{ $main_owner?->name }} identificado con la C.C./Nit. No. {{ $main_owner?->identification_number }}, y/o actual propietario, poseedor, usufructuario, solidario o responsable del predio referido, obligación que equivale a la suma de {{ $debtInWords }} M/CTE (${{ number_format($grandTotal, 2) }}), discriminados en los siguientes periodos gravables y conceptos que permiten calcular el monto de la obligación, así:
                            </p>
                        </td>
                    </tr>
                </table>

                @if(isset($owners) && count($owners) > 1)
                    <table>
                        <tr>
                            <td colspan="2" class="text-center fw-bold bg-gray">
                                Propietarios
                            </td>
                        </tr>
                        <tr>
                            <th class="fw-bold">Identificación</th>
                            <th class="fw-bold">Nombres y apellidos</th>
                        </tr>
                        @foreach($owners as $owner)
                            <tr>
                                <td>{{ $owner->identification_number }}</td>
                                <td>{{ $owner->name }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif

                <table>
                    <tr>
                        <td colspan="2">
                            <p class="fs-1 vertical-top fw-bold">Referencia Catastral</p>
                            <p class="fs-1">{{ $property->cadastral_code }}</p>
                        </td>
                        <td>
                            <p class="fs-1 vertical-top fw-bold">Matricula inmobiliaria</p>
                            <p class="fs-1">{{ $property->registration_number ?? 'N/A' }}</p>
                        </td>
                        <td colspan="3">
                            <p class="fs-1 vertical-top fw-bold">Dirección</p>
                            <p class="fs-1">{{ $latest_record?->address }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <p class="fs-1 vertical-top fw-bold">Nombres y apellidos</p>
                            <p class="fs-1">{{ $main_owner?->name }}</p>
                        </td>
                        <td colspan="2">
                            <p class="fs-1 vertical-top fw-bold">Identificación</p>
                            <p class="fs-1">{{ $main_owner?->identification_number }}</p>
                        </td>
                        <td>
                            <p class="fs-1 vertical-top fw-bold">Área del terreno </p>
                            <p class="fs-1">{{ $latest_record?->hectares ?? 0 }} Ha - {{ $latest_record?->square_meters ?? 0 }} m2</p>
                        </td>
                        <td colspan="2">
                            <p class="fs-1 vertical-top fw-bold">Área construida</p>
                            <p class="fs-1">{{ $latest_record?->built_area ?? 0 }} m2</p>
                        </td>
                    </tr>
                </table>
            </div>
            <table class="border-none body-table">
                <tr class="bg-primary p-1">
                    <th class="fs-0">Vigencia</th>
                    <th class="fs-0">Avaluo</th>
                    <th class="fs-0">Tasa x mil</th>
                    <td class="fs-0">Predial</td>
                    <td class="fs-0">Interes</td>
                    <td class="fs-0">Bomberil</td>
                    <td class="fs-0">Interes</td>
                    <td class="fs-0">Ambiental</td>
                    <td class="fs-0">Interes</td>
                    <td class="fs-0">Total</td>
                </tr>
                <tbody>
                    @foreach($assessments as $assessment)
                        @php
                            $propertyDetail = $assessment->property_detail;
                            $fireDetail = $assessment->fire_department_detail;
                            $environmentalDetail = $assessment->environmental_detail;

                            // v0.1 added every discount back into the "Predial" column.
                            $grossPredial = ($propertyDetail?->net_amount ?? 0)
                                + ($propertyDetail?->incentive_discount ?? 0)
                                + ($propertyDetail?->interest_discount ?? 0)
                                + ($fireDetail?->interest_discount ?? 0)
                                + ($environmentalDetail?->interest_discount ?? 0);
                        @endphp
                        <tr>
                            <td class="fs-s-1">{{ $assessment->fiscal_year }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($assessment->record?->appraisal_value ?? 0, 0, ',', '.') }} </td>
                            <td class="fs-s-1">{{ $propertyDetail?->rate?->value }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($grossPredial, 0, ',', '.') }} </td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($propertyDetail?->interest ?? 0, 0, ',', '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($fireDetail?->net_amount ?? 0, 0, ',', '.') }}  </td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($fireDetail?->interest ?? 0, 0, ',', '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($environmentalDetail?->net_amount ?? 0, 0, ',', '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($environmentalDetail?->interest ?? 0, 0, ',', '.') }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($assessment->total, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach

                    @if($notice->prior_years_amount)
                        <tr>
                            <td class="fs-s-1 fw-bold" colspan="9" style="text-align: left;">
                                Años anteriores ({{ $notice->prior_years_from }} - {{ $notice->prior_years_to }})
                            </td>
                            <td class="fs-s-1 fw-bold" style="white-space: nowrap;">${{ number_format($notice->prior_years_amount, 0, ',', '.') }}</td>
                        </tr>
                    @endif

                    <tr>
                        <td class="fs-0 bg-primary fw-bold" colspan="9" style="text-align: left;">Total</td>
                        <td class="fs-0 bg-primary fw-bold" style="white-space: nowrap;">${{ number_format($grandTotal, 0, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
            <table class="border-none">
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            Los intereses de mora se liquidaran hasta el momento del pago total, calculados de conformidad con las normas legales vigentes.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none fw-bold text-center fs-2">RECURSOS</td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            Contra la presente Liquidación Oficial procede el Recurso de Reconsideración, el cual deberá interponerse ante la Secretaría de Hacienda, dentro de los dos (2) meses siguientes a la notificación del presente acto, en virtud de los {{ $financiero['art_notificacion'] }} y siguientes del {{ $financiero['art_predial'] }} Una vez en firme el presente acto administrativo presta merito ejecutivo.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none fw-bold text-center fs-2">CONSTANCIA DE NOTIFICACIÓN</td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            La notificación de la factura se realizará mediante inserción en la página web de la Alcaldía del {{ tenant()->entity }} {{ tenant()->website }} y, simultáneamente con la publicación en medios físicos en el registro, cartelera o lugar visible de la Secretaría de Hacienda de la Alcaldía, conforme al articulo 69 de la ley 1111 del 2006, modificado por el artículo 58 de la ley 1430 del 2010, posteriormente modificada por el artículo 354 de la ley 1819 del 2016 y articulos 37 y 431 del {{ $financiero['art_predial'] }}.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            De conformidad con el Decreto 2150 de 1995 y la resolucion No 424 del 09 de octubre del 2024, la firma mecánica aquí plasmada tiene validez para todos los efectos legales.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none">
                        <p>
                            Dada en el {{ tenant()->name }} {{ $formalDate }}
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
                                    <img src="data:image/png;base64,{{ tenant()->firma }}" height="60" width="140" alt="">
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

            {{-- v0.1 hardcoded this block; kept verbatim for output fidelity. --}}
            <div class="margin-break">
                <p class="text-left">
                    Proyectó: Carlos Stiven Rojas Mosquera
                </p>
                <p class="text-left">
                    Asesor Tributario
                </p>
                <p class="text-left">
                    CPS 050 de 2026
                </p>
            </div>
        </main>

        @if($isWord)
            @include('pdf.treasury.property-tax.partials.persuasive-notice-footer')
        @endif
    </body>
</html>
