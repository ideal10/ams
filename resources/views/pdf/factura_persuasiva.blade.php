@php
$limite = 25;
$constante = 25;
$limiteLastTable = 7;

$vigencias = array_values(array_filter($facturaPersuasiva->data['liquidacion']['vigencias'] ?? [], function($v) {
    return $v['selected'] ?? $v['isSelected'] ?? false;
}));

$longitud = count($vigencias);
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

$imagePath = '';

if(strstr(tenant()->imagen, 'tenants')){
    $imagePath = url('storage/' . tenant()->imagen);
} else {
    $imagePath = 'data:image/png;base64,' . tenant()->imagen;
}

$date = $facturaPersuasiva->fecha_factura ?? $date;
$date = \Illuminate\Support\Carbon::parse($date);
// Formatear la fecha actual
$formattedDate = 'a los ' . $days[$date->day] . ' (' . $date->day . ') días de ' . $months[$date->month] . ' del (' . $date->year . ')';

$vigenciRes = $date->year;

// Mostrar el resultado

//dd($carbon->format('Y'));
//sumar el total de la deuda

$deudaTotal = array_reduce($vigencias, function ($carry, $item) {
    return $carry + ($item['total_liquidacion'] ?? 0);
}, 0);

if (!function_exists('numero_a_letras')) {
    function numero_a_letras($numero) {
        $basico = ['', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve', 'veinte', 'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco', 'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];
        $decenas = ['', '', 'veinte', 'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa'];
        $centenas = ['', 'ciento', 'doscientos', 'trescientos', 'cuatrocientos', 'quinientos', 'seiscientos', 'setecientos', 'ochocientos', 'novecientos'];

        if ($numero == 0) return 'cero';
        if ($numero < 30) return $basico[$numero];

        if ($numero < 100) {
            $unidades = $numero % 10;
            return $decenas[floor($numero / 10)] . ($unidades ? ' y ' . $basico[$unidades] : '');
        }

        if ($numero == 100) return 'cien';

        if ($numero < 1000) {
            $resto = $numero % 100;
            return $centenas[floor($numero / 100)] . ($resto ? ' ' . numero_a_letras($resto) : '');
        }

        if ($numero < 2000) {
            $resto = $numero % 1000;
            return 'mil' . ($resto ? ' ' . numero_a_letras($resto) : '');
        }

        if ($numero < 1000000) {
            $resto = $numero % 1000;
            $parteMil = floor($numero / 1000);
            $textoMil = numero_a_letras($parteMil);
            if (substr($textoMil, -3) == 'uno') $textoMil = substr($textoMil, 0, -1);
            return $textoMil . ' mil' . ($resto ? ' ' . numero_a_letras($resto) : '');
        }

        if ($numero == 1000000) return 'un millón';

        if ($numero < 2000000) {
            $resto = $numero % 1000000;
            return 'un millón' . ($resto ? ' ' . numero_a_letras($resto) : '');
        }

        if ($numero < 1000000000) {
            $resto = $numero % 1000000;
            $parteMillon = floor($numero / 1000000);
            $textoMillon = numero_a_letras($parteMillon);
            if (substr($textoMillon, -3) == 'uno') $textoMillon = substr($textoMillon, 0, -1);
            return $textoMillon . ' millones' . ($resto ? ' ' . numero_a_letras($resto) : '');
        }

        return (string)$numero;
    }
}
$deudaLetras = strtoupper(numero_a_letras(floor($deudaTotal))) . ' PESOS';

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
                text-align: justify;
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
            .page-num::before{
                /* content: "Página " counter(page); */
            }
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
        @if(!isset($isWord) || !$isWord)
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
                    {{-- <td colspan="10" class="border-none"></td> --}}
                    <td class="border-none">
                        <p class="fs-s-1 text-right page-num"></p>
                    </td>
                </tr>
            </table>
        </footer>
        @endif

        <main>
                <div>
                    <table>
                        <tr>
                            <td rowspan="3" class="w33">
                                <div style="display: block; margin-left: auto; margin-right: auto; font-size: 16px; text-align: center;">
                                    <img src="{{ $imagePath }}"  height="80" width="80"alt="">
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
                            <td colspan="10" class="border-none fw-bold text-center fs-2">Factura No. {{ $facturaPersuasiva->consecutivo }} - {{ $vigenciRes }}</td>
                        </tr>
                        <tr>
                            <td colspan="10" class="border-none fw-bold text-center fs-2">DETERMINACIÓN Y/O LIQUIDACIÓN DEL IMPUESTO PREDIAL UNIFICADO Y SUS SOBRETASAS A TRAVÉS DEL SISTEMA DE FACTURACIÓN {{ strtoupper(tenant()->nombre) }}</td>
                        </tr>

                        <tr>
                            <td colspan="10" class="border-none">
                                <p>
                                    La Secretaría de Hacienda del {{ tenant()->nombre }}, en uso de sus facultades legales y reglamentarias, especialmente las conferidas en el Art.66 Ley 383 de 1997; Art.59 Ley 788 de 2002; articulo 69 de la ley 1111 del 2006, modificado por el artículo 58 de la ley 1430 del 2010, posteriormente modificada por el artículo 354 de la ley 1819 del 2016 y {{ $configBasica->art_predial }} profiere el presente acto administrativo de determinación y liquidación del Impuesto Predial Unificado, tasas y sobretasas, a través del sistema de facturación con relación al predio identificado con cedula catastral No.{{ $facturaPersuasiva->data['codigo_catastro'] }} denominado y/o ubicado en {{ $facturaPersuasiva->data['direccion'] }} zona {{ subStr($facturaPersuasiva->data['codigo_catastro'], 0, 2) === '00' ? 'Rural' : 'Urbana' }}, del {{ tenant()->nombre }} , y con cargo al contribuyente {{ $facturaPersuasiva->data['nombre_propietario'] }} identificado con la C.C./Nit. No. {{ $facturaPersuasiva->data['documento'] }}, y/o actual propietario, poseedor, usufructuario, solidario o responsable del predio referido, obligación que equivale a la suma de {{ $deudaLetras }} M/CTE (${{ number_format($deudaTotal,2) }}), discriminados en los siguientes periodos gravables y conceptos que permiten calcular el monto de la obligación, así:
                                </p>
                            </td>

                        </tr>
                    </table>

                    <!-- Recorrer las el array de propietarios si hay mas de uno crear una tabla para mostrar cedula y nombres  -->
                    @if (count($facturaPersuasiva->data['propietarios']) > 1)
                        <table class="w-full border border-gray-400 border-collapse mt-4">

                            <tr>
                                <td colspan="2"
                                    class="text-center font-bold text-lg py-2 border border-gray-400 bg-gray-200">
                                    Propietarios
                                </td>
                            </tr>

                            <tr>
                                <th class="border border-gray-400 px-3 py-2 text-left font-bold bg-gray-100">
                                    Identificación
                                </th>

                                <th class="border border-gray-400 px-3 py-2 text-left font-bold bg-gray-100">
                                    Nombres y apellidos
                                </th>
                            </tr>

                            @foreach ($facturaPersuasiva->data['propietarios'] as $propietario)
                                <tr>
                                    <td class="border border-gray-400 px-3 py-2 w-1/4">
                                        {{ $propietario['documento'] }}
                                    </td>

                                    <td class="border border-gray-400 px-3 py-2">
                                        {{ $propietario['nombre_propietario'] }}
                                    </td>
                                </tr>
                            @endforeach

                        </table>
                    @endif

                    <table>
                        <tr>
                            <td colspan="2" >
                                <p class="fs-1 vertical-top fw-bold">Referencia Catastral</p>
                                <p class="fs-1">{{ $facturaPersuasiva->data['codigo_catastro'] }}</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Matricula inmobiliaria</p>
                                <p class="fs-1">{{ $facturaPersuasiva->data['matricula_inmobiliaria'] ?? 'N/A' }}</p>
                            </td>
                            <td colspan="3" >
                                <p class="fs-1 vertical-top fw-bold">Dirección</p>
                                <p class="fs-1">{{ $facturaPersuasiva->data['direccion'] }}</p>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Nombres y apellidos</p>
                                <p class="fs-1">{{$facturaPersuasiva->data['nombre_propietario']}}</p>
                            </td>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Identificación</p>
                                <p class="fs-1">{{ $facturaPersuasiva->data['documento'] }}</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold fw-bold">Área del terreno </p>
                                <p class="fs-1">{{ $facturaPersuasiva->data['hectareas'] ?? 0 }} Ha - {{ $facturaPersuasiva->data['metros_cuadrados'] ?? 0 }} m2</p>
                            </td>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Área construida</p>
                                <p class="fs-1">{{ $facturaPersuasiva->data['area_construida'] ?? 0 }} m2</p>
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
                        <td class="fs-0">Total</td>
                    </tr>
                    <tbody>
                        @foreach ($vigencias as $v)
                            <tr>
                                <td class="fs-s-1">{{ $v['vigencia'] ?? '' }}</td>
                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($v['valor_avaluo'] ?? 0,0,',','.')}} </td>
                                <td class="fs-s-1">{{ $v['tasa_por_mil'] ?? '' }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($v['predial'] + ($v['predial_descuento'] ?? 0) + ($v['predial_descuento_intereses'] ?? 0) + ($v['bomberil_descuento_intereses'] ?? 0) + ($v['ambiental_descuento_intereses'] ?? 0) ?? 0,0,',','.')}} </td>
                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($v['predial_intereses'] ?? 0,0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($v['bomberil'] ?? 0,0,',','.') }}  </td>
                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($v['bomberil_intereses'] ?? 0,0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($v['ambiental'] ?? 0,0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($v['ambiental_intereses'] ?? 0,0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($v['total_liquidacion'] ?? 0,0,',','.') }}</td>
                            </tr>
                        @endforeach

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
                                Contra la presente Liquidación Oficial procede el Recurso de Reconsideración, el cual deberá interponerse ante la Secretaría de Hacienda, dentro de los dos (2) meses siguientes a la notificación del presente acto, en virtud de los {{ $configBasica->art_notificacion }} y siguientes del {{ $configBasica->art_predial }} Una vez en firme el presente acto administrativo presta merito ejecutivo.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none fw-bold text-center fs-2">CONSTANCIA DE NOTIFICACIÓN</td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none">
                            <p >
                                La notificación de la factura se realizará mediante inserción en la página web de la Alcaldía del {{ tenant()->entidad }} {{ tenant()->pagina }} y, simultáneamente con la publicación en medios físicos en el registro, cartelera o lugar visible de la Secretaría de Hacienda de la Alcaldía, conforme al articulo 69 de la ley 1111 del 2006, modificado por el artículo 58 de la ley 1430 del 2010, posteriormente modificada por el artículo 354 de la ley 1819 del 2016 y articulos 37 y 431 del {{ $configBasica->art_predial }}.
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
                                Dada en el {{ tenant()->nombre }} {{ $formattedDate }}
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
                                    <img src="data:image/png;base64,{{ tenant()->firma }}" height="60" width="140" class="absolute top-0 left-1/2 transform -translate-x-1/2 -translate-y-1/2  m-0 p-0"" alt="">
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
                <!-- 
                agregar quien proyecto la factura, en la aprte de abajo con una letra pequeña
                Proyectó:
                Carlos Stiven Rojas Mosquera
                Asesor Tributario
                CPS 050 de 2026
                -->

                <div class="margin-break">
                    <p class="text-xs text-left">
                        Proyectó: Carlos Stiven Rojas Mosquera
                    </p>
                    <p class="text-xs text-left">
                        Asesor Tributario
                    </p>
                    <p class="text-xs text-left">
                        CPS 050 de 2026
                    </p>
                </div>

        </main>
        
        @if(isset($isWord) && $isWord)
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
                    {{-- <td colspan="10" class="border-none"></td> --}}
                    <td class="border-none">
                        <p class="fs-s-1 text-right page-num"></p>
                    </td>
                </tr>
            </table>
        </footer>
        @endif

    </body>
</html>
