@php
$limite = 25;
$constante = 25;
$limiteLastTable = 7;

$longitud = count($resolucion);
$index = 0;
$limite = 0;

$date = new \Illuminate\Support\Carbon();
$days = [
    1 => 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ',
    'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO',
    'DIECINUEVE', 'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO',
    'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE', 'TREINTA', 'TREINTA Y UNO'
];

$months = [
    1 => 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SEPTIEMBRE',
    'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'
];

$date = $resolucion[0]['fecha_factura'] ?? $date;
$date = \Illuminate\Support\Carbon::parse($date);
// Formatear la fecha actual
$formattedDate = 'a los ' . $days[$date->day] . ' (' . $date->day . ') días de ' . $months[$date->month] . ' del (' . $date->year . ')';

// Mostrar el resultado

//dd($carbon->format('Y'));
//sumar el total de la deuda

$deudaTotal = array_reduce($resolucion, function ($carry, $item) {
    return $carry + $item['total_liquidacion'];
});
//dd($resolucion[0]['resolucion']);

//dd($configBasica->art_predial);

@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <style type="text/css">
            body {
                font-family:Arial, Helvetica, sans-serif;
            }

            p {
                font-size: 9pt;
                margin:0;
                margin-bottom:5px;
                padding: 0;
            }
            .m-0{
                margin: 0;
            }
            .t-1 {
                color:#E05A10;
            }

            .t-2 {
                color:#03071E;
            }

            .t-3 {
                color:#6D6A75;
            }

            .text-white{
                color:#fff;
            }
            .w10{
                width:10%;
            }
            .w33{
                width:33.33%;
            }
            .w55{
                width:55%;
            }
            .w50{
                width:50%;
            }
            .w15{
                width:15%;
            }
            .w100{
                width:100%;
            }
            .fs-s-1{
                font-size:6pt
            }
            .fs-0{
                font-size:7pt
            }
            .fs-1{
                font-size: 7pt;
            }
            .fs-2{
                font-size: 10pt;
            }
            .fs-3{
                font-size: 10pt;
            }
            .fs-4{
                font-size: 16pt;
            }
            .fs-5{
                font-size: 20pt;
            }
            .fw-bold{
                font-weight: bold;
            }
            .fw-semibold{
                font-weight:500;
            }
            .p-1{
                padding: 5px 10px;
            }
            hr{border:0; border-top: 1px solid #CCC;}
            h4{margin: 0;}
            table{
                margin: 10px 0;
                width:100%;
                max-width:600px;
                border: 1px solid #CCC;
                border-spacing: 0;
            }
            table tr td, table tr th{
                padding: 5px 6px;
                font-size: 12px;
                font-weight: normal;
                border: 1px solid #CCC;
            }

            .body-table td {
                text-align: right;
            }

            .border-none{
                border: none
            }
            .border-dotted{
                border:none;
                border-top: 2px dashed black;
            }
            .bg-primary{
                background: #b5d8fc;
            }
            .bg-dark{
                background: #000;
            }
            .bg-gray{
                background: #ccc;
            }
            .table-active{
                background-color: #CCC;
            }
            .text-center{
                text-align: center;
            }
            .text-right{
                text-align: right;
            }
            .vertical-top{
                vertical-align: top;
            }
            .page-break-after{
                page-break-after: always;
            }

            .margin-break{
                margin-top:7rem;
            }
            /* .page-num::before{
                content: "Página " counter(page) " de " counter(pages);
            } */
            footer {
                position: fixed;
                bottom: 0;
                left: 0px;
                right: 0px;
                height: 30px;
                width: 100vw;
            }
            header{
                position: fixed;
                top: 0;
                left: 0px;
                right: 0px;
                height: 120px;
                width: 100vw;
            }
            .state{
                top: 50%;
                left: 50%;
                position: fixed;
                font-size: 4cm;
                color:#FF0000;
                opacity: 0.5;
                transform: translate(-50%,-50%);
                z-index: -10;
                text-transform: uppercase;
            }

            .barcode {
                margin-top: 5mm;
                width: 140mm;
                height: 14mm;
            }
        </style>
    </head>
    <body>
        <footer>
            <table class="border-none">
                <tr>
                    <td colspan="10" class="border-none align-center">
                        <p class="text-center fs-0 m-0">{{ tenant()->lema }}</p>
                        <p class="text-center fs-0 m-0">Dirección: {{ tenant()->direccion }} - teléfono: {{ tenant()->telefono }}</p>
                        <p class="text-center fs-0 m-0">Correo: {{ tenant()->correo }} - Sitio web: {{ tenant()->pagina }}</p>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" class="border-none text-center">
                        <p class="fs-s-1 m-0 page-number">Página <span class="page"></span> de <span class="total"></span></p>
                    </td>
                </tr>
            </table>
            
            <script type="text/php">
                if (isset($pdf)) {
                    $font = $fontMetrics->get_font("Arial, Helvetica, sans-serif", "normal");
                    $size = 8;
                    $pageText = "Página " . $PAGE_NUM . " de " . $PAGE_COUNT;
                    $y = $pdf->get_height() - 20;
                    $x = $pdf->get_width() - 50;
                    $pdf->text($x, $y, $pageText, $font, $size);
                }
            </script>
        </footer>

        <main>
                <div>
                    <table>
                        <tr>
                            <td rowspan="3" class="w33">
                                <div style="display: block; margin-left: auto; margin-right: auto; font-size: 16px; text-align: center;">
                                    <img src="data:image/png;base64,{{ tenant()->imagen }}"  height="60" width="60"alt="">
                                </div>
                            </td>
                            <td rowspan="3" class="w33 text-center">
                                <p class="fs-2">{{ tenant()->nombre }}</p>
                                <p>NIT: {{ tenant()->nit }}</p>
                                <p>{{ tenant()->entidad }}</p>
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
                            <td colspan="10" class="border-none fw-bold text-center fs-2">Factura No. {{ $resolucion[0]['resolucion'] }} - {{ $resolucion[0]['vigencia'] }}</td>
                        </tr>
                        <tr>
                            <td colspan="10" class="border-none fw-bold text-center fs-2">DETERMINACIÓN DEL IMPUESTO PREDIAL UNIFICADO - ACTO DE LIQUIDACIÓN OFICIAL SECRETARÍA DE HACIENDA {{ strtoupper(tenant()->nombre) }}</td>
                        </tr>

                        <tr>
                            <td colspan="10" class="border-none">
                                <p>
                                    La Secretaría de Hacienda del {{ tenant()->nombre }}, en uso de sus facultades legales y especialmente las conferidas en el Art.66 Ley 383 de 1997; Art.59 Ley 788 de 2002; {{ $configBasica->art_predial }} Estatuto Tributario Municipal profiere el presente acto de liquidación del Impuesto Predial Unificado, tasas y sobretasas, con relación al predio identificado con cedula catastral No.{{ $resolucion[0]['cedula_catastral'] }} denominado y/o ubicado en {{ $resolucion[0]['direccion'] }} zona {{ subStr($resolucion[0]['cedula_catastral'], 0, 2) === '00' ? 'Rural' : 'Urbana' }}, del {{ tenant()->nombre }} , y con cargo al contribuyente {{ $resolucion[0]['nombre_propietario'] }} identificado con la C.C./Nit. No. {{ $resolucion[0]['documento'] }}, y/o actual propietario o poseedor del predio referido, deuda que equivale a la suma de  (${{ number_format($deudaTotal,2) }}), discriminados en los siguientes periodos gravables y conceptos que permiten calcular el monto de la obligación, así:
                                </p>
                            </td>

                        </tr>
                    </table>
                    <table>
                        <tr>
                            <td colspan="3" >
                                <p class="fs-1 vertical-top fw-bold">Referencia Catastral</p>
                                <p class="fs-1">{{ $resolucion[0]['cedula_catastral'] }}</p>
                            </td>
                            <td colspan="3" >
                                <p class="fs-1 vertical-top fw-bold">Dirección</p>
                                <p class="fs-1">{{ $resolucion[0]['direccion'] }}</p>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Nombres y apellidos</p>
                                <p class="fs-1">{{$resolucion[0]['nombre_propietario']}}</p>
                            </td>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Identificación</p>
                                <p class="fs-1">{{ $resolucion[0]['documento'] }}</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold fw-bold">Área del terreno </p>
                                <p class="fs-1">{{ $infoPredio['hectareas'] }} Ha - {{ $infoPredio['metros_cuadrados'] }} m2</p>
                            </td>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Área construida</p>
                                <p class="fs-1">{{ $infoPredio['area_construida'] }} m2</p>
                            </td>
                        </tr>
                    </table>
                </div>
                <table class="border-none body-table">
                    <tr class="bg-primary  p-1">
                        <th class="fs-0">Vigencia</th>
                        <th class="fs-0">Avaluo</th>
                        <th class="fs-0">Tasa x mil</th>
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
                        @for ($j =  $index; $j < $longitud; $j++)
                            {{-- @php
                                $total += $periodosFacturados[$j]['total_liquidacion'];
                            @endphp
                            @if ($j > $limite)
                                @php
                                $index += $constante + 1;
                                $limite += $constante + 1;
                                @endphp
                                @break
                            @endif --}}
                            <tr>
                                <td class="fs-s-1">{{ $resolucion[$j]['vigencia'] }}</td>
                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion[$j]['valor_avaluo'],0,',','.')}} </td>
                                <td class="fs-s-1">{{ $resolucion[$j]['tasa_por_mil'] }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion[$j]['predial'],0,',','.')}} </td>
                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion[$j]['predial_intereses'],0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion[$j]['bomberil'],0,',','.') }}  </td>
                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion[$j]['bomberil_intereses'],0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion[$j]['ambiental'],0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion[$j]['ambiental_intereses'],0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion[$j]['predial_descuento'] + $resolucion[$j]['predial_descuento_intereses'] + $resolucion[$j]['bomberil_descuento_intereses'] + $resolucion[$j]['ambiental_descuento_intereses'],0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion[$j]['total_liquidacion'],0,',','.') }}</td>
                            </tr>
                        @endfor

                    </tbody>
                </table>
                <table class="border-none">
                    <tr>
                        <td colspan="10" class="border-none fw-bold text-center fs-2">RECURSOS</td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none">
                            <p>
                                Contra la presente Liquidación Oficial procede el Recurso de Reconsideración, el cual deberá interponerse ante el Alcalde Municipal, dentro de los dos (2) meses siguientes a la notificación del presente acto, en virtud de los {{ $configBasica->art_notificacion }} Una vez en firme el presente acto administrativo presta merito ejecutivo.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none fw-bold text-center fs-2">CONSTANCIA DE NOTIFICACIÓN</td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none">
                            <p >
                                La notificación de la factura se realizará mediante inserción en la página web de la Alcaldía del {{ tenant()->entidad }} {{ tenant()->pagina }} y, simultáneamente con la publicación en medios físicos en el registro, cartelera o lugar visible de la Secretaría de Hacienda de la Alcaldía conforme al artículo No.354 Ley 1819 de 2016.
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
                                De conformidad con el Decreto 2150 de 1995 y la Resolución No. 90 de mayo 9 de 2025, la firma mecánica aquí plasmada tiene validez para todos los efectos legales.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none">
                            <p>
                                Dada en el {{ tenant()->entidad }} {{ $formattedDate }}
                            </p>
                        </td>
                    </tr>
                </table>



                <table class="border-none">
                    <tr>
                        <td colspan="10" class="border-none fw-bold text-center fs-2">NOTIFÍQUESE Y CÚMPLASE</td>
                    </tr>
                    <tr>
                        <td colspan="7" class="border-none">

                        </td>
                        <td class="border-none">
                            <div class="relative m-0 p-0">
                                <div class="flex justify-center  m-0 p-0"">
                                    <img src="data:image/png;base64,{{ tenant()->firma }}" height="80" width="200" class="absolute top-0 left-1/2 transform -translate-x-1/2 -translate-y-1/2  m-0 p-0"" alt="">
                                </div>
                                <div class="fw-bold fs-2">
                                    {{ $tesoParametros->nombreteso }}
                                    <br>
                                    SECRETARÍA DE HACIENDA
                                </div>
                            </div>
                        </td>
                    </tr>
                </table>

        </main>

    </body>
</html>
