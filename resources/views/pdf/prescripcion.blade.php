@php
    $limite = 14;
    $constante = 14;
    //$vigencias = [1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17];
    //echo $prescripcion->data['liquidacion']['vigencias'];
    $periodosPrescripcion = array_values(array_filter($prescripcion->data['liquidacion']['vigencias'], function($filter) {
        return $filter['isSelected'] ?? $filter['selected'] ?? false;
    }));
    //dd($periodosPrescripcion);
    //$vigencias = $prescripcion->data['liquidacion']['vigencias'];
    $longitud = count($periodosPrescripcion);
    $tablas = ceil($longitud/$limite) > 0 ? ceil($longitud/$limite) : 1;
    $index = 0;

    $estatutoFlags = [
        'bomberil' => false,
        'ambiental' => false,
        'alumbrado' => false,
        'descuento_interes' => false,
        'descuento_incentivo' => false
    ];

    //dd($prescripcion->data);

    array_walk($periodosPrescripcion, function($vigencia) use (&$estatutoFlags) {
        if ($vigencia['estatuto']['bomberil']) {
            $estatutoFlags['bomberil'] = true;
        }

        if ($vigencia['estatuto']['ambiental']) {
            $estatutoFlags['ambiental'] = true;
        }

        if ($vigencia['estatuto']['alumbrado']) {
            $estatutoFlags['alumbrado'] = true;
        }

        if ($vigencia['predial_descuento_intereses'] > 0){
            $estatutoFlags['descuento_interes'] = true;
        }

        if ($vigencia['predial_descuento'] > 0){
            $estatutoFlags['descuento_incentivo'] = true;
        }
    });

    $imagePath = '';

    if (strstr((string) tenant()->imagen, 'tenants')) {
        $imagePath = url('storage/' . tenant()->imagen);
    } elseif (tenant()->imagen) {
        $imagePath = 'data:image/png;base64,' . tenant()->imagen;
    }
@endphp

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <style type="text/css">
            .fi{
                font-style: italic;
            }
            body {
                font-family: Arial, Helvetica, sans-serif;
            }

            p {
                font-size: 9pt;
                margin: 0;
                margin-bottom: 5px;
                padding: 0;
            }
            .t-1 {
                color: #E05A10;
            }

            .t-2 {
                color: #03071E;
            }

            .t-3 {
                color: #6D6A75;
            }

            .text-white {
                color: #fff;
            }
            .w10 {
                width: 10%;
            }
            .w33 {
                width: 33.33%;
            }
            .w55 {
                width: 55%;
            }
            .w50 {
                width: 50%;
            }
            .w15 {
                width: 15%;
            }
            .w100 {
                width: 100%;
            }
            .fs-s-1 {
                font-size: 6pt
            }
            .fs-0 {
                font-size: 7.2pt
            }
            .fs-1 {
                font-size:  8pt;
            }
            .fs-2 {
                font-size: 12pt;
            }
            .fs-3 {
                font-size: 14pt;
            }
            .fs-4 {
                font-size: 16pt;
            }
            .fs-5 {
                font-size: 20pt;
            }
            .fw-bold {
                font-weight: bold;
            }
            .fw-semibold {
                font-weight: 500;
            }
            .p-1 {
                padding: 5px 10px;
            }
            hr {
                border: 0;
                border-top: 1px solid #CCC;
            }
            h4 {
                margin: 0;
            }
            table {
                margin: 10px 0;
                width: 100%;
                max-width: 600px;
                border: 1px solid #CCC;
                border-spacing: 0;
            }
            table tr td, table tr th {
                padding: 5px 6px;
                font-size: 12px;
                font-weight: normal;
                border: 1px solid #CCC;
            }

            .body-table td {
                text-align: right;
            }

            .border-none {
                border: none
            }
            .bg-primary {
                background: #b5d8fc;
            }
            .bg-dark {
                background: #000;
            }
            .bg-gray {
                background: #ccc;
            }
            .table-active {
                background-color: #CCC;
            }
            .text-center {
                text-align: center;
            }
            .text-right {
                text-align: right;
            }
            .vertical-top {
                vertical-align: top;
            }
            .mb-3{
                margin-bottom: 1rem;
            }
            footer {
                position: fixed;
                bottom: 0;
                left: 0px;
                right: 0px;
                height: 60px;
                width: 100vw;
            }
            .page-num::before{
                content: 'Página ' counter(page)
            }
        </style>
    </head>
    <body>
        <footer>
            
            <table class="border-none">
                <tr><td colspan="10" class="border-none"></td></tr>

                <tr>
                    <td colspan="10" class="border-none">
                        <p class="text-center fs-0">Dirección: {{ tenant()->address }} - teléfono: {{ tenant()->phone_number }}</p>
                        <p class="text-center fs-0">Correo: {{ tenant()->email }} - Sitio web: {{ tenant()->website }}</p>
                    </td>
                </tr>

                <tr>
                    <td class="border-none">
                        <p class="fs-s-1 text-start">Fecha y hora elaboración: {{ $prescripcion->created_at->format('Y-m-d H:i:s') }}</p>
                    </td>

                    <td class="border-none">
                        <p class="fs-s-1 text-center">Fecha y hora impresión: {{ now()->format('Y-m-d H:i:s') }}</p>
                    </td>

                    <td class="border-none" colspan="8">
                        <p class="fs-s-1 text-center">Dirección IP: {{ $prescripcion->ip }}</p>
                    </td>

                    <td class="border-none"><p class="fs-s-1 text-right page-num"></p></td>
                </tr>
            </table>
        </footer>
        <main>
            @for ($i = 0;  $i < $tablas; $i++)
                <div>
                    <table>
                        <tr>
                            <td rowspan="2" class="w33">
                                <div style="display: block; margin-left: auto; margin-right: auto; font-size: 16px; text-align: center;">
                                    <img src="{{ $imagePath }}" width="80" height="80" alt="">
                                </div>
                            </td>
                            <td rowspan="2" class="w33 text-center">
                                <p class="fs-3">{{ tenant()->name }}</p>
                                <p>NIT: {{ tenant()->identification_number }}</p>
                                <p>{{ tenant()->entity }}</p>
                            </td>
                            <td class="bg-primary w-33 fs-3 fw-bold text-center">No. Prescripción</td>
                        </tr>
                        <tr>
                            <td class="text-center">{{ $prescripcion->id }}</td>
                        </tr>
                    </table>
                    <table class="border-none">
                        <tr>
                            <td colspan="10" class="border-none bg-primary fw-bold text-center fs-3">PRESCRIPCION IMPUESTO PREDIAL</td>
                        </tr>
                        <tr><td class="border-none" colspan="10"></td></tr>
                    </table>
                    <table>
                        <tr class="bg-primary ">
                            <td colspan="6" class="fw-bold">No. DE RESOLUCIÓN</td>
                            
                        </tr>
                        <tr>
                            <td colspan="6">
                                <p class="fs-1 vertical-top fw-bold">Resolución</p>
                                <p>{{ $prescripcion->resolucion }}</p>
                            </td>
                        </tr>
                        <tr class="bg-primary ">
                            <td colspan="6" class="fw-bold">A. INFORMACIÓN DEL PREDIO</td>
                        </tr>
                        <tr>
                            <td colspan="">
                                <p class="fs-1 vertical-top fw-bold">Referencia Catastral</p>
                                <p>{{ $prescripcion->data['codigo_catastro'] }}</p>
                            </td>
                            <td colspan="">
                                <p class="fs-1 vertical-top fw-bold">Total</p>
                                <p>{{ $prescripcion->data['total'] }}</p>
                            </td>
                            <td colspan="">
                                <p class="fs-1 vertical-top fw-bold">Orden</p>
                                <p>{{ $prescripcion->data['orden'] }}</p>
                            </td>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Dirección del predio</p>
                                <p>{{ $prescripcion->data['direccion'] }}</p>
                            </td>
                            <td colspan="">
                                <p class="fs-1 vertical-top fw-bold">Avaluo vigente</p>
                                <p>${{ number_format($prescripcion->data['valor_avaluo'],0,',','.') }}</p>
                            </td>
                        </tr>
                        <tr class="bg-primary">
                            <td colspan="6" class="fw-bold">B. IDENTIFICACIÓN DEL SUJETO PASIVO DEL IMPUESTO PREDIAL UNIFICADO</td>
                        </tr>
                        <tr>
                            <td colspan="3">
                                <p class="fs-1 vertical-top fw-bold">Nombres y apellidos</p>
                                <p>{{ $prescripcion->data['nombre_propietario'] }}</p>
                            </td>
                            <td colspan="3">
                                <p class="fs-1 vertical-top fw-bold">Identificación</p>
                                <p>{{ $prescripcion->data['documento'] }}</p>
                            </td>
                        </tr>
                        <tr class="bg-primary">
                            <td colspan="3" class="fw-bold">C. INFORMACIÓN SOBRE ÁREA DEL PREDIO</td>
                            <td colspan="3" class="fw-bold">D. CLASIFICACIÓN DEL PREDIO</td>
                        </tr>
                        <tr>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold fw-bold">Área del terreno </p>
                                <p>{{ $prescripcion->data['hectareas'] }} Ha - {{ $prescripcion->data['metros_cuadrados'] }} m2</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Área construida</p>
                                <p>{{ $prescripcion->data['area_construida'] }} m2</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Tipo de predio</p>
                                <p> {{ $prescripcion->data['predio_tipo'] }}</p>
                            </td>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Destino socioeconómico</p>
                                <p>{{ $prescripcion->data['destino_economico'] }}</p>
                            </td>
                        </tr>
                    </table>
                </div>

                <div>
                    <table class="border-none">
                        <tr>
                            <td colspan="10" class="border-none bg-primary fw-bold text-center fs-3">DETALLE DE LA PRESCRIPCION</td>
                        </tr>
                        <tr><td class="border-none" colspan="10"></td></tr>
                    </table>

                    <table class="body-table">
                        <tr class="bg-primary  p-1">
                            <th class="fs-0">Vigencia</th>
                            <th class="fs-0">Avaluo</th>
                            <th class="fs-0">Tasa x mil</th>
                            @if($estatutoFlags['descuento_incentivo'])
                                <th class="fs-0">Valor<br>Predial</th>
                                <th class="fs-0">Descuento<br>Incentivo</th>
                            @endif
                            <th class="fs-0">Recaudo<br>Predial</th>
                            <th class="fs-0">Intereses<br>Predial</th>
                            @if($estatutoFlags['descuento_interes'])
                                <th class="fs-0">Descuento <br> Intereses Predial</th>
                            @endif
                            @if($estatutoFlags['bomberil'])
                                <th class="fs-0">Sobretasa bomberil</th>
                            @endif
                            @if($estatutoFlags['ambiental'])
                                <th class="fs-0">Sobretasa ambiental</th>
                            @endif
                            @if($estatutoFlags['alumbrado'])
                                <th class="fs-0">Alumbrado</th>
                            @endif
                            <th class="fs-0">Intereses<br>Sobretasas (Bom. + Amb.)</th>
                            <th class="fs-0">Total</th>
                        </tr>
                        <tbody>
                            @for ( $j =  $index;  $j < $longitud ;  $j++)
                                @if ($j > $limite)
                                    @php
                                        $index += $constante+1;
                                        $limite +=$constante+1;
                                    @endphp
                                    @break
                                @endif
                                <tr>
                                    <td class="fs-s-1">{{ $periodosPrescripcion[$j]['vigencia'] }}</td>
                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['valor_avaluo'],0,',','.')}} </td>
                                    <td class="fs-s-1">{{ $periodosPrescripcion[$j]['tasa_por_mil'] }}</td>
                                    @if($estatutoFlags['descuento_incentivo'])
                                        <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['predial'] + $periodosPrescripcion[$j]['predial_descuento'],0,',','.')}} </td>
                                        <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['predial_descuento'],0,',','.') }}</td>
                                    @endif
                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['predial'],0,',','.') }}  </td>

                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['predial_intereses'],0,',','.') }}</td>

                                    @if($estatutoFlags['descuento_interes'])
                                        <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['predial_descuento_intereses'],0,',','.') }}</td>
                                    @endif
                                    @if ($estatutoFlags['bomberil'])
                                        <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['bomberil'],0,',','.') }}</td>
                                    @endif
                                    @if ($estatutoFlags['ambiental'])
                                        <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['ambiental'],0,',','.') }}</td>
                                    @endif
                                    @if ($estatutoFlags['alumbrado'])
                                        <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['alumbrado'],0,',','.') }}</td>
                                    @endif

                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['bomberil_intereses'] + $periodosPrescripcion[$j]['ambiental_intereses'],0,',','.') }}</td>

                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosPrescripcion[$j]['total_liquidacion'],0,',','.') }}</td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                    @if ($i+1 != $tablas)
                    <div style="page-break-after: always;"></div>
                    @endif
                @endfor
                <table class="body-table">
                    <tr class="bg-primary  p-1">
                        <th class="fs-0 fw-bold">Total recuado predial</th>
                        @if($estatutoFlags['bomberil'])
                            <th class="fs-0 fw-bold">Total bomberil</th>
                        @endif
                        @if($estatutoFlags['ambiental'])
                            <th class="fs-0 fw-bold">Total ambiental</th>
                        @endif
                        @if($estatutoFlags['alumbrado'])
                            <th class="fs-0 fw-bold">Total alumbrado</th>
                        @endif
                        <th class="fs-0 fw-bold">Total intereses</th>
                        <th class="fs-0 fw-bold">Total descuento intereses</th>
                        <th class="fs-0 fw-bold">Total Prescrito</th>
                    </tr>
                    <tbody>
                        <tr>
                            <td class="fs-0" style="white-space: nowrap;">${{ number_format($prescripcion->data['totales']['predial'], 0, ',', '.') }}</td>
                            @if($estatutoFlags['bomberil'])
                                <td class="fs-0" style="white-space: nowrap;">${{ number_format($prescripcion->data['totales']['bomberil'], 0, ',', '.') }}</td>
                            @endif
                            @if($estatutoFlags['ambiental'])
                                <td class="fs-0" style="white-space: nowrap;">${{ number_format($prescripcion->data['totales']['ambiental'], 0, ',', '.') }}</td>
                            @endif
                            @if($estatutoFlags['alumbrado'])
                                <td class="fs-0" style="white-space: nowrap;">${{ number_format($prescripcion->data['totales']['alumbrado'], 0, ',', '.') }}</td>
                            @endif
                            <td class="fs-0" style="white-space: nowrap;">${{ number_format(0, 0, ',', '.') }}</td>
                            <td class="fs-0" style="white-space: nowrap;">${{ number_format($prescripcion->data['totales']['descuentos'], 0, ',', '.') }}</td>
                            <td class="fs-0" style="white-space: nowrap;">${{ number_format($prescripcion->data['totales']['liquidacion'], 0, ',', '.') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </main>

    </body>
</html>
