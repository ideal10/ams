@php
$limite = 26;
$constante = 26;
$limiteLastTable = 7;
$periodosFacturados = array_values(array_filter($facturaPredial->data['liquidacion']['vigencias'], function($filter) {
    return $filter['isSelected'] ?? $filter['selected'] ?? false;
}));
$longitud = count($periodosFacturados);
$tablas = ceil($longitud/$limite) > 0 ? ceil($longitud/$limite) : 1;
$index = 0;
$total = array_reduce($periodosFacturados, fn($a, $b) => $a + $b['total_liquidacion'], 0);
$periodoFacturado = $periodosFacturados[count($periodosFacturados) - 1]['vigencia'] . ' - ' . $periodosFacturados[0]['vigencia'];
$estatutoFlags = [
    'bomberil' => false,
    'ambiental' => false,
    'alumbrado' => false,
    'descuento_interes' => false,
    'descuento_incentivo' => false,
    'otros_cobros' => false
];

$imagePath = '';

if(strstr(tenant()->imagen, 'tenants')){
    $imagePath = url('storage/' . tenant()->imagen);
} else {
    $imagePath = 'data:image/png;base64,' . tenant()->imagen;
}

array_walk($periodosFacturados, function($vigencia) use (&$estatutoFlags) {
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

    if (isset($vigencia['cobro_recibo_caja']) && $vigencia['cobro_recibo_caja'] > 0) {
        $estatutoFlags['otros_cobros'] = true;
    }
});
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
            .page-num::before{
                content: 'Página ' counter(page)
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
        <footer>
            <table class="border-none">
                <tr ><td colspan="10" class="border-none"></td></tr>
                <tr>
                    <td colspan="10" class="border-none">
                        <p class="text-center fs-0 m-0">Dirección: {{ tenant()->direccion }} - teléfono: {{ tenant()->telefono }}</p>
                        <p class="text-center fs-0 m-0">Correo: {{ tenant()->correo }} - Sitio web: {{ tenant()->pagina }}</p>
                    </td>
                </tr>
                <tr >
                    <td class= "border-none">
                        <p class="fs-s-1 text-start">Elaboración: {{ $facturaPredial->created_at->setTimezone('America/Bogota')->format('Y-m-d H:i:s') }}</p>
                    </td>
                    <td class="border-none">
                        <p class="fs-s-1 text-center">Impresión: {{ now()->setTimezone('America/Bogota')->format('Y-m-d H:i:s') }}</p>
                    </td>
                    <td class="border-none" colspan="6">
                        <p class="fs-s-1 text-center">Dirección IP: {{ $facturaPredial->ip }}</p>
                    </td>
                    <td class="border-none" colspan="2">
                        <p class="fs-s-1 text-right page-num"></p>
                    </td>
                </tr>
            </table>
        </footer>
        @if(!$facturaPredial->state)
        <div class="state">anulado</div>
        @endif
        <main>
            @for ($i = 0; $i < $tablas; $i++)
                <div>
                    <table>
                        <tr>
                            <td rowspan="4" class="w33">
                                <div style="display: block; margin-left: auto; margin-right: auto; font-size: 16px; text-align: center;">
                                    <img src="{{ $imagePath }}" height="80" width="80" alt="">
                                </div>
                            </td>
                            <td rowspan="4" class="w33 text-center">
                                <p class="fs-2">{{ tenant()->nombre }}</p>
                                <p>NIT: {{ tenant()->nit }}</p>
                                <p>{{ tenant()->entidad }}</p>
                            </td>
                            {{-- <td class="bg-primary w-33 fs-2 fw-bold text-center">No. de liquidación</td> --}}
                            <td class="bg-primary w-33 fs-2 fw-bold text-center">No. de recibo</td>
                        </tr>
                        <tr>
                            <td class="text-center">{{ $facturaPredial->id }}</td>
                        </tr>
                        <tr>
                            <td class="bg-primary w-33 fs-2 fw-bold text-center">Fecha de liquidación</td>
                        </tr>
                        <tr>
                            <td class="text-center">{{ (new \Illuminate\Support\Carbon($facturaPredial->created_at))->setTimezone('America/Bogota')->format('d/m/Y') }}</td>
                        </tr>
                    </table>
                    <table class="border-none">
                        <tr>
                            <td colspan="10" class="border-none bg-primary fw-bold text-center fs-3">Recibo de cobro impuesto predial unificado</td>
                        </tr>
                    </table>
                    <table>
                        <tr>
                            <td colspan="2" >
                                <p class="fs-1 vertical-top fw-bold">Referencia Catastral</p>
                                <p class="fs-1">{{ $facturaPredial->data['codigo_catastro']}}</p>
                            </td>
                            @if(isset($facturaPredial->data['matricula_inmobiliaria']))
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Matrícula Inmobiliaria</p>
                                <p class="fs-1">{{ $facturaPredial->data['matricula_inmobiliaria']}}</p>
                            </td>
                            @endif
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Dirección</p>
                                <p class="fs-1">{{ $facturaPredial->data['direccion']}}</p>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Nombres y apellidos</p>
                                <p class="fs-1">{{ $facturaPredial->data['nombre_propietario']}}</p>
                            </td>
                            <td colspan="2">
                                <p class="fs-1 vertical-top fw-bold">Identificación</p>
                                <p class="fs-1">{{ $facturaPredial->data['documento']}}</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold fw-bold">Área del terreno </p>
                                <p class="fs-1">{{ $facturaPredial->data['hectareas']}} Ha - {{ $facturaPredial->data['metros_cuadrados']}} m2</p>
                            </td>
                            <td>
                                <p class="fs-1 vertical-top fw-bold">Área construida</p>
                                <p class="fs-1">{{ $facturaPredial->data['area_construida']}} m2</p>
                            </td>
                        </tr>
                    </table>
                </div>
                <table class="border-none body-table">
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
                        @if($estatutoFlags['otros_cobros'])
                            <th class="fs-0">Otros<br>cobros</th>
                        @endif
                        <th class="fs-0">Intereses<br>Sobretasas (Bom. + Amb.)</th>

                        <th class="fs-0">Total</th>
                    </tr>
                    <tbody>
                        @for ($j =  $index; $j < $longitud; $j++)
                            @php
                                // $total is now calculated at the beginning to avoid duplication on page breaks
                            @endphp
                            @if ($j > $limite)
                                @php
                                $index += $constante + 1;
                                $limite += $constante + 1;
                                @endphp
                                @break
                            @endif
                            <tr>
                                <td class="fs-s-1">{{ $periodosFacturados[$j]['vigencia'] }}</td>
                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['valor_avaluo'],0,',','.')}} </td>
                                <td class="fs-s-1">{{ $periodosFacturados[$j]['tasa_por_mil'] }}</td>
                                @if($estatutoFlags['descuento_incentivo'])
                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['predial'] + $periodosFacturados[$j]['predial_descuento'],0,',','.')}} </td>
                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['predial_descuento'],0,',','.') }}</td>
                                @endif
                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['predial'],0,',','.') }}  </td>
                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['predial_intereses'],0,',','.') }}</td>
                                @if($estatutoFlags['descuento_interes'])
                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['predial_descuento_intereses'],0,',','.') }}</td>
                                @endif
                                @if ($estatutoFlags['bomberil'])
                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['bomberil'],0,',','.') }}</td>
                                @endif
                                @if ($estatutoFlags['ambiental'])
                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['ambiental'],0,',','.') }}</td>
                                @endif
                                @if ($estatutoFlags['alumbrado'])
                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['alumbrado'],0,',','.') }}</td>
                                @endif
                                @if ($estatutoFlags['otros_cobros'])
                                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['cobro_recibo_caja'] ?? 0,0,',','.') }}</td>
                                @endif

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['bomberil_intereses'] + $periodosFacturados[$j]['ambiental_intereses'],0,',','.') }}</td>

                                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format($periodosFacturados[$j]['total_liquidacion'],0,',','.') }}</td>
                            </tr>
                        @endfor

                        @if(count($periodosFacturados) > 1)
                            <tr>
                                <td class="fs-0 bg-primary fw-bold content-center" colspan="3">
                                    Total
                                </td>
                                @if($estatutoFlags['descuento_incentivo'])
                                    <td class="fs-0">
                                        ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['predial'] + $b['predial_descuento'], 0),0,',','.') }}
                                    </td>
                                    <td class="fs-0">
                                        ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['predial_descuento'], 0),0,',','.') }}
                                    </td>
                                @endif
                                <td class="fs-0">
                                    ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['predial'], 0),0,',','.') }}
                                </td>
                                <td class="fs-0">
                                    ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['predial_intereses'], 0),0,',','.') }}
                                </td>
                                @if($estatutoFlags['descuento_interes'])
                                    <td class="fs-0">
                                        ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['predial_descuento_intereses'], 0),0,',','.') }}
                                    </td>
                                @endif
                                @if ($estatutoFlags['bomberil'])
                                    <td class="fs-0">
                                        ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['bomberil'], 0),0,',','.') }}
                                    </td>
                                @endif
                                @if ($estatutoFlags['ambiental'])
                                    <td class="fs-0">
                                        ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['ambiental'], 0),0,',','.') }}
                                    </td>
                                @endif
                                @if ($estatutoFlags['alumbrado'])
                                    <td class="fs-0">
                                        ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['alumbrado'], 0),0,',','.') }}
                                    </td>
                                @endif
                                @if ($estatutoFlags['otros_cobros'])
                                    <td class="fs-0">
                                        ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + ($b['cobro_recibo_caja'] ?? 0), 0),0,',','.') }}
                                    </td>
                                @endif
                                <td class="fs-0">
                                    ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['bomberil_intereses'] + $b['ambiental_intereses'], 0),0,',','.') }}
                                </td>
                                <td class="fs-0">
                                    ${{ number_format(array_reduce($periodosFacturados, fn ($a, $b) => $a + $b['total_liquidacion'], 0),0,',','.') }}
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
                <table>
                    <tr>
                        <td class="fs-2 bg-primary fw-bold">
                            Pague hasta
                        </td>
                        <td class="text-center">
                            <p class="fs-0 vertical-top fw-bold">Fecha</p>
                            <p class="fs-0">{{ (new \Illuminate\Support\Carbon($facturaPredial->data['pague_hasta']))->setTimezone('America/Bogota')->format('d/m/Y') }}</p>
                        </td>
                        <td class="text-right">
                            <p class="fs-0 vertical-top fw-bold">Valor</p>
                            <p class="fs-0">${{ number_format($total,0,',','.') }}</p>
                        </td>
                    </tr>
                    @if($facturaPredial->data['factura_pagada'])
                        <tr>
                            <td class="fs-2 bg-green-400 fw-bold text-center" colspan="3">
                                Factura Pagada
                            </td>
                        </tr>
                    @endif
                </table>
                @if($longitud-$index <= $limiteLastTable && $i == $tablas-1)
                    <table class="border-none" >
                        {{-- <tr>
                            <td class="border-none text-center fs-s-1"  colspan="10">
                                Contra la presente liquidacion procede el recurso de reconsideracion dentro de los dos (2) meses siguientes a su notificacion
                            </td>
                        </tr> --}}
                        <tr><td class="border-none text-center fw-bold fs-0" colspan="10">Copia contribuyente</td></tr>
                        <tr><td class="border-dotted" colspan="10"></td></tr>
                        <tr>
                            <td colspan="10" class="border-none text-center">
                                <p class="fs-0">{{ tenant()->nombre }}</p>
                                <p class="fs-0">{{ tenant()->entidad }}</p>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="4" >
                                <p class="fs-0 vertical-top fw-bold">Referencia Catastral</p>
                                <p class="fs-0">{{ $facturaPredial->data['codigo_catastro'] }}</p>
                            </td>
                            <td colspan="3">
                                <p class="fs-0 vertical-top fw-bold">Periodo facturado</p>
                                <p class="fs-0">{{ $periodoFacturado }}</p>
                            </td>
                            <td colspan="3">
                                <p class="fs-0 vertical-top fw-bold">No liquidación</p>
                                <p class="fs-0">{{ $facturaPredial->id }}</p>
                            </td>
                        </tr>

                        @if (tenant()->mostrar_barcode)
                            @if (tenant()->mostrar_barcode == 'S')
                                <tr>
                                    <td colspan="10" class="border-none text-center"><img src="data:image/png;base64,{{ $facturaPredial->data['barcode']['img'] }}" class="barcode" alt="barcode" /></td>
                                </tr>
                                <tr>
                                    <td colspan="10" class="border-none text-center">
                                        <p class="fs-s-1">{{ $facturaPredial->data['barcode']['human'] }}</p>
                                        <p class="fs-s-1">
                                            Señor Cajero: Por favor no colocar el sello en el código de barras
                                        </p>
                                    </td>
                                </tr>
                            @endif
                        @else
                            <tr>
                                <td colspan="10" class="border-none text-center"><img src="data:image/png;base64,{{ $facturaPredial->data['barcode']['img'] }}" class="barcode" alt="barcode" /></td>
                            </tr>
                            <tr>
                                <td colspan="10" class="border-none text-center">
                                    <p class="fs-s-1">{{ $facturaPredial->data['barcode']['human'] }}</p>
                                    <p class="fs-s-1">
                                        Señor Cajero: Por favor no colocar el sello en el código de barras
                                    </p>
                                </td>
                            </tr>
                        @endif

                        <tr><td class="border-none text-center fw-bold fs-0" colspan="10">Copia banco</td></tr>
                        <tr><td class="border-dotted" colspan="10"></td></tr>
                        <tr>
                            <td colspan="10" class="border-none text-center">
                                <p class="fs-0">{{ tenant()->nombre }}</p>
                                <p class="fs-0">{{ tenant()->entidad }}</p>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="4" >
                                <p class="fs-0 vertical-top fw-bold">Referencia Catastral</p>
                                <p class="fs-0">{{ $facturaPredial->data['codigo_catastro'] }}</p>
                            </td>
                            <td colspan="3">
                                <p class="fs-0 vertical-top fw-bold">Periodo facturado</p>
                                <p class="fs-0">{{ $periodoFacturado }}</p>
                            </td>
                            <td colspan="3">
                                <p class="fs-0 vertical-top fw-bold">No liquidación</p>
                                <p class="fs-0">{{ $facturaPredial->id }}</p>
                            </td>
                        </tr>
                        @if (tenant()->mostrar_barcode)
                            @if (tenant()->mostrar_barcode == 'S')
                                <tr>
                                    <td colspan="10" class="border-none text-center"><img src="data:image/png;base64,{{ $facturaPredial->data['barcode']['img'] }}" class="barcode" alt="barcode" /></td>
                                </tr>
                                <tr>
                                    <td colspan="10" class="border-none text-center">
                                        <p class="fs-s-1">{{ $facturaPredial->data['barcode']['human'] }}</p>
                                        <p class="fs-s-1">
                                            Señor Cajero: Por favor no colocar el sello en el código de barras
                                        </p>
                                    </td>
                                </tr>
                            @endif
                        @else
                            <tr>
                                <td colspan="10" class="border-none text-center"><img src="data:image/png;base64,{{ $facturaPredial->data['barcode']['img'] }}" class="barcode" alt="barcode" /></td>
                            </tr>
                            <tr>
                                <td colspan="10" class="border-none text-center">
                                    <p class="fs-s-1">{{ $facturaPredial->data['barcode']['human'] }}</p>
                                    <p class="fs-s-1">
                                        Señor Cajero: Por favor no colocar el sello en el código de barras
                                    </p>
                                </td>
                            </tr>
                        @endif
                    </table>
                @endif
                @if($i+1 != $tablas)
                    <div style="page-break-after: always;"></div>
                @endif
            @endfor
            @if($longitud-$index > $limiteLastTable )
                <div style="page-break-after: always;"></div>
                <table class="border-none" >
                    {{-- <tr>
                        <td class="border-none text-center fs-0"  colspan="10">
                            Contra la presente liquidacion procede el recurso de reconsideracion dentro de los dos (2) meses siguientes a su notificacion
                        </td>
                    </tr> --}}
                    <tr><td class="border-none text-center fw-bold fs-0" colspan="10">Copia contribuyente</td></tr>
                    <tr><td class="border-dotted" colspan="10"></td></tr>
                    <tr>
                        <td colspan="10" class="border-none text-center">
                            <p class="fs-0">{{ tenant()->nombre }}</p>
                            <p class="fs-0">{{ tenant()->entidad }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="4" >
                            <p class="fs-0 vertical-top fw-bold">Referencia Catastral</p>
                            <p class="fs-0">{{ $facturaPredial->data['codigo_catastro'] }}</p>
                        </td>
                        <td colspan="3">
                            <p class="fs-0 vertical-top fw-bold">Periodo facturado</p>
                            <p class="fs-0">{{ $periodoFacturado }}</p>
                        </td>
                        <td colspan="3">
                            <p class="fs-0 vertical-top fw-bold">No liquidación</p>
                            <p class="fs-0">{{ $facturaPredial->id }}</p>
                        </td>
                    </tr>
                    @if (tenant()->mostrar_barcode)
                        @if (tenant()->mostrar_barcode == 'S')
                            <tr>
                                <td colspan="10" class="border-none text-center"><img src="data:image/png;base64,{{ $facturaPredial->data['barcode']['img'] }}" class="barcode" alt="barcode" /></td>
                            </tr>
                            <tr>
                                <td colspan="10" class="border-none text-center">
                                    <p class="fs-s-1">{{ $facturaPredial->data['barcode']['human'] }}</p>
                                    <p class="fs-s-1">
                                        Señor Cajero: Por favor no colocar el sello en el código de barras
                                    </p>
                                </td>
                            </tr>
                        @endif
                    @else
                        <tr>
                            <td colspan="10" class="border-none text-center"><img src="data:image/png;base64,{{ $facturaPredial->data['barcode']['img'] }}" class="barcode" alt="barcode" /></td>
                        </tr>
                        <tr>
                            <td colspan="10" class="border-none text-center">
                                <p class="fs-s-1">{{ $facturaPredial->data['barcode']['human'] }}</p>
                                <p class="fs-s-1">
                                    Señor Cajero: Por favor no colocar el sello en el código de barras
                                </p>
                            </td>
                        </tr>
                    @endif
                    <tr><td class="border-none text-center fw-bold fs-0" colspan="10">Copia banco</td></tr>
                    <tr><td class="border-dotted" colspan="10"></td></tr>
                    <tr>
                        <td colspan="10" class="border-none text-center">
                            <p class="fs-0">{{ tenant()->nombre }}</p>
                            <p class="fs-0">{{ tenant()->entidad }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="4" >
                            <p class="fs-0 vertical-top fw-bold">Referencia Catastral</p>
                            <p class="fs-0">{{ $facturaPredial->data['codigo_catastro'] }}</p>
                        </td>
                        <td colspan="3">
                            <p class="fs-0 vertical-top fw-bold">Periodo facturado</p>
                            <p class="fs-0">{{ $periodoFacturado }}</p>
                        </td>
                        <td colspan="3">
                            <p class="fs-0 vertical-top fw-bold">No liquidación</p>
                            <p class="fs-0">{{ $facturaPredial->id }}</p>
                        </td>
                    </tr>
                    @if (tenant()->mostrar_barcode)
                        @if (tenant()->mostrar_barcode == 'S')
                            <tr>
                                <td colspan="10" class="border-none text-center"><img src="data:image/png;base64,{{ $facturaPredial->data['barcode']['img'] }}" class="barcode" alt="barcode" /></td>
                            </tr>
                            <tr>
                                <td colspan="10" class="border-none text-center">
                                    <p class="fs-s-1">{{ $facturaPredial->data['barcode']['human'] }}</p>
                                    <p class="fs-s-1">
                                        Señor Cajero: Por favor no colocar el sello en el código de barras
                                    </p>
                                </td>
                            </tr>
                        @endif
                    @else
                        <tr>
                            <td colspan="10" class="border-none text-center"><img src="data:image/png;base64,{{ $facturaPredial->data['barcode']['img'] }}" class="barcode" alt="barcode" /></td>
                        </tr>
                        <tr>
                            <td colspan="10" class="border-none text-center">
                                <p class="fs-s-1">{{ $facturaPredial->data['barcode']['human'] }}</p>
                                <p class="fs-s-1">
                                    Señor Cajero: Por favor no colocar el sello en el código de barras
                                </p>
                            </td>
                        </tr>
                    @endif
                </table>
            @endif
        </main>

    </body>
</html>
