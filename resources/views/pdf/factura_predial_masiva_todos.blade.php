@php
// ==============================================
// CONFIGURACIÓN INICIAL Y OPTIMIZACIÓN DE MEMORIA
// ==============================================

// Aumentar límite de memoria (si es posible)
@ini_set('memory_limit', '256M'); // Aumentar límite de memoria
$batchSize = 30; // Número de resoluciones por lote

// Agrupar resoluciones por número optimizando memoria
$resolucionesAgrupadas = [];
foreach ($resoluciones as $resolucion) {
    $resolucionesAgrupadas[$resolucion['resolucion']][] = $resolucion;
}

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

// Configuración de fechas optimizada
$date = now();
$date = $resoluciones ? $resoluciones[0]['fecha_factura'] : now();
$date = \Illuminate\Support\Carbon::parse($date);
$formattedDate = 'a los ' . $days[$date->day] . ' (' . $date->day . ') días de ' . $months[$date->month] . ' del (' . $date->year . ')';

$vigenciRes = $date->year;

// Liberar memoria inmediatamente
unset($resoluciones);
@endphp

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style type="text/css">
        body { font-family:Arial, Helvetica, sans-serif; margin:0; padding:0; }
        p { font-size:9pt; margin:0 0 5px 0; padding:0; }
        table { width:100%; border-collapse:collapse; margin:10px 0; }
        table tr td, table tr th { padding:5px 6px; font-size:12px; border:1px solid #CCC; }
        .text-center { text-align:center; }
        .text-right { text-align:right; }
        .fw-bold { font-weight:bold; }
        .page-break-after { page-break-after:always; }
        footer { position:fixed; bottom:0; left:0; right:0; height:30px; }
        .w33 { width:33.33%; }
        .fs-0 { font-size:7pt; }
        .fs-1 { font-size:8pt; }
        .fs-2 { font-size:10pt; }
        .fs-s-1 { font-size:6pt; }
        .border-none { border:none; }
        .bg-primary { background:#b5d8fc; }
        .p-1 { padding:5px 10px; }
        .m-0 { margin:0; }
        .align-center { text-align:center; }
        .vertical-top { vertical-align:top; }
        .body-table td { text-align:right; }
        .page-num::before{
                content: "Página " counter(page);/*  " de " counter(pages); */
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
                {{-- <td colspan="12" class="border-none"></td> --}}
                <td class="border-none">
                    {{-- <p class="fs-s-1 text-right page-num"></p> --}}
                </td>
            </tr>
        </table>
    </footer>

    <main>
        @php
            // Contador para control de lotes
            $currentCount = 0;
            $totalGroups = count($resolucionesAgrupadas);
            
        @endphp

        @foreach($resolucionesAgrupadas as $numeroResolucion => $resolucionesGrupo)
            @php
                // Obtener información del primer registro del grupo
                $resolucionActual = $resolucionesGrupo[0];
                
                $infoPredio = $resolucionActual['infoPredio'];
                
                // Calcular deuda total para este grupo
                $deudaTotal = 0;
                foreach ($resolucionesGrupo as $resolucion) {
                    $deudaTotal += $resolucion['total_liquidacion'];
                }
                
                $currentCount++;
            @endphp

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
                        <td colspan="10" class="border-none fw-bold text-center fs-2">Factura No. {{ $numeroResolucion }} - {{ $vigenciRes }}</td>
                    </tr>
                    <tr>
                        <td colspan="10" class="border-none fw-bold text-center fs-2">DETERMINACIÓN DEL IMPUESTO PREDIAL UNIFICADO - ACTO DE LIQUIDACIÓN OFICIAL SECRETARÍA DE HACIENDA {{ strtoupper(tenant()->nombre) }}</td>
                    </tr>

                    <tr>
                        <td colspan="10" class="border-none">
                            <p>
                                La Secretaría de Hacienda del {{ tenant()->nombre }}, en uso de sus facultades legales y especialmente las conferidas en el Art.66 Ley 383 de 1997; Art.59 Ley 788 de 2002; {{ $configBasica->art_predial }} Estatuto Tributario Municipal profiere el presente acto de liquidación del Impuesto Predial Unificado, tasas y sobretasas, con relación al predio identificado con cedula catastral No.{{ $resolucionActual['cedula_catastral'] }} denominado y/o ubicado en {{ $resolucionActual['direccion'] }} zona {{ subStr($resolucionActual['cedula_catastral'], 0, 2) === '00' ? 'Rural' : 'Urbana' }}, del {{ tenant()->nombre }} , y con cargo al contribuyente {{ $resolucionActual['nombre_propietario'] }} identificado con la C.C./Nit. No. {{ $resolucionActual['documento'] }}, y/o actual propietario o poseedor del predio referido, deuda que equivale a la suma de  (${{ number_format($deudaTotal,2) }}), discriminados en los siguientes periodos gravables y conceptos que permiten calcular el monto de la obligación, así:
                            </p>
                        </td>
                    </tr>
                </table>
                <table>
                    <tr>
                        <td colspan="3" >
                            <p class="fs-1 vertical-top fw-bold">Referencia Catastral</p>
                            <p class="fs-1">{{ $resolucionActual['cedula_catastral'] }}</p>
                        </td>
                        <td colspan="3" >
                            <p class="fs-1 vertical-top fw-bold">Dirección</p>
                            <p class="fs-1">{{ $resolucionActual['direccion'] }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <p class="fs-1 vertical-top fw-bold">Nombres y apellidos</p>
                            <p class="fs-1">{{ $resolucionActual['nombre_propietario'] }}</p>
                        </td>
                        <td colspan="2">
                            <p class="fs-1 vertical-top fw-bold">Identificación</p>
                            <p class="fs-1">{{ $resolucionActual['documento'] }}</p>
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
                    @foreach($resolucionesGrupo as $resolucion)
                        <tr>
                            <td class="fs-s-1">{{ $resolucion['vigencia'] }}</td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion['valor_avaluo'],0,',','.')}} </td>
                            <td class="fs-s-1">{{ $resolucion['tasa_por_mil'] }}</td>

                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion['predial'],0,',','.')}} </td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion['predial_intereses'],0,',','.') }}</td>

                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion['bomberil'],0,',','.') }}  </td>
                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion['bomberil_intereses'],0,',','.') }}</td>

                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion['ambiental'],0,',','.') }}</td>

                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion['ambiental_intereses'],0,',','.') }}</td>

                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion['predial_descuento'] + $resolucion['predial_descuento_intereses'] + $resolucion['bomberil_descuento_intereses'] + $resolucion['ambiental_descuento_intereses'],0,',','.') }}</td>

                            <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($resolucion['total_liquidacion'],0,',','.') }}</td>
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
                    <td colspan="7" class="border-none"></td>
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

            @if(!$loop->last)
                <div class="page-break-after"></div>
            @endif

            @php
                // Liberar memoria después de procesar cada grupo
                if($loop->iteration % $batchSize === 0) gc_collect_cycles();
                unset($resolucionesGrupo, $resolucionActual, $infoPredio);
            @endphp
        @endforeach
    </main>
</body>
</html>