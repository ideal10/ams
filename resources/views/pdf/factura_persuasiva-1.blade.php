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
    $unidades=$numero % 10;
    return $decenas[floor($numero / 10)] . ($unidades ? ' y ' . $basico[$unidades] : '' );
    }

    if ($numero==100) return 'cien' ;

    if ($numero < 1000) {
    $resto=$numero % 100;
    return $centenas[floor($numero / 100)] . ($resto ? ' ' . numero_a_letras($resto) : '' );
    }

    if ($numero==1000) return 'mil' ;

    if ($numero < 2000) {
    $resto=$numero % 1000;
    return 'mil' . ($resto ? ' ' . numero_a_letras($resto) : '' );
    }

    if ($numero < 1000000) {
    $resto=$numero % 1000;
    $parteMil=floor($numero / 1000);
    $textoMil=numero_a_letras($parteMil);
    if (substr($textoMil, -3)=='uno' ) $textoMil=substr($textoMil, 0, -1);
    return $textoMil . ' mil' . ($resto ? ' ' . numero_a_letras($resto) : '' );
    }

    if ($numero==1000000) return 'un millón' ;

    if ($numero < 2000000) {
    $resto=$numero % 1000000;
    return 'un millón' . ($resto ? ' ' . numero_a_letras($resto) : '' );
    }

    if ($numero < 1000000000) {
    $resto=$numero % 1000000;
    $parteMillon=floor($numero / 1000000);
    $textoMillon=numero_a_letras($parteMillon);
    if (substr($textoMillon, -3)=='uno' ) $textoMillon=substr($textoMillon, 0, -1);
    return $textoMillon . ' millones' . ($resto ? ' ' . numero_a_letras($resto) : '' );
    }

    return (string)$numero;
    }
    }
    $deudaLetras=strtoupper(numero_a_letras(floor($deudaTotal))) . ' PESOS' ;
    @endphp

    <!DOCTYPE html>
    <html lang="es">

    <head>
        <meta charset="utf-8">
        <title>Factura IPU</title>
        <style type="text/css">
            @page {
                margin: 15px 30px 10px 30px;
            }

            body {
                font-family: Arial, Helvetica, sans-serif;
                font-size: 8.2pt;
                line-height: 1.25;
                color: #000;
            }

            p {
                margin: 0 0 4px 0;
                text-align: justify;
            }

            .text-center {
                text-align: center;
            }

            .text-right {
                text-align: right;
            }

            .fw-bold {
                font-weight: bold;
            }

            .text-red {
                color: #ff0000;
            }

            table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 4px;
                margin-bottom: 4px;
            }

            th,
            td {
                padding: 3px 5px;
                border: 1px solid #000;
            }

            .no-border th,
            .no-border td {
                border: none;
            }

            .bg-gray {
                background-color: #f2f2f2;
            }
        </style>
    </head>

    <body>

        <!-- Header Table -->
        <table style="width: 100%; border-collapse: collapse; border: 1px solid black; margin-bottom: 8px;">
            <tr>
                <td rowspan="2" style="width: 15%; text-align: center; border: 1px solid black; padding: 1px; vertical-align: middle;">
                    @if($imagePath)
                    <img src="{{ $imagePath }}" height="70" width="70" alt="Logo">
                    @endif
                </td>
                <td rowspan="2" style="width: 45%; text-align: center; border: 1px solid black; font-weight: bold; font-size: 10pt; padding: 4px; vertical-align: middle;">
                    {{ strtoupper(tenant()->nombre) }}<br>
                    DEPARTAMENTO DEL {{ strtoupper(tenant()->departamento ?? 'META') }}<br>
                    NIT. {{ tenant()->nit }}
                </td>
                <td style="border: 1px solid black; border-right: 1px solid black; border-bottom: 1px solid black; text-align: center; font-weight: bold; font-size: 8pt; padding: 3px; width: 20%;">SECRETARIA FINANCIERA</td>
                <td style="border: 1px solid black; border-right: 1px solid black; border-bottom: 1px solid black; text-align: center; font-size: 6.5pt; padding: 3px; width: 10%;">ASJA-DA-F-02</td>
                <td style="border: 1px solid black; border-bottom: 1px solid black; text-align: center; font-size: 6.5pt; padding: 3px; width: 10%;">COD TRD: 120</td>
            </tr>
            <tr>
                <td style="border: 1px solid black; border-right: 1px solid black; text-align: center; font-weight: bold; font-size: 7.5pt; padding: 3px; width: 20%;">SISTEMA DE FACTURACION IPU</td>
                <td style="border: 1px solid black; border-right: 1px solid black; text-align: center; font-size: 6.5pt; padding: 3px; width: 10%;">VERSION: 002</td>
                <td style="border: 1px solid black; text-align: center; font-size: 6.5pt; padding: 3px; width: 10%;">FECHA: 21/06/2024</td>
            </tr>
        </table>

        <!-- Invoice Number -->
        <div class="text-center fw-bold" style="font-size: 11pt; margin-top: 6px; margin-bottom: 10px;">
            FACTURA No. <span class="text-black">{{ $facturaPersuasiva->consecutivo }}-{{ $vigenciRes }}</span>
        </div>

        <!-- Title -->
        <div class="text-center fw-bold" style="font-size: 8.5pt; margin-bottom: 12px; padding: 0 10px; line-height: 1.2;">
            DETERMINACION Y/O LIQUIDACION DEL IMPUESTO PREDIAL UNIFICADO Y SUS SOBRETASAS A TRAVES DEL SISTEMA DE FACTURACION-{{ strtoupper(tenant()->nombre) }} ({{ strtoupper(tenant()->departamento ?? 'META') }})
        </div>

        <!-- Main Paragraph -->
        <p style="font-size: 9pt; line-height: 1.25; margin-bottom: 9px;">
            La Secretaria Financiera del {{ tenant()->nombre }} ({{ tenant()->departamento ?? 'Meta' }}), en uso de sus facultades legales y reglamentarias, especialmente las conferidas en el Art.66 Ley 383 de 1997, Art.59 Ley 788 de 2002, artículo 69 de la Ley 1111 de 2006, modificado por el artículo 58 de la Ley 1430 de 2010, posteriormente modificada por el artículo 354 Ley 1819 de 2016 y {{ $configBasica->art_predial ?? 'Acuerdo N°025 de 2018' }}, profiere el presente acto administrativo de determinación y liquidación del Impuesto Predial Unificado, Tasas y Sobretasas, a través del sistema de facturación, con cargo al contribuyente <span class="text-black fw-bold">{{ $facturaPersuasiva->data['nombre_propietario'] }}</span> identificado(a) con la C.C. o NIT. No. <span class="text-black fw-bold">{{ $facturaPersuasiva->data['documento'] }}</span> y/o actual propietario, poseedor usufructuario, solidario o responsable, del predio relacionado a continuación y por las vigencias y conceptos que permiten calcular el monto de la obligación, así:
        </p>

        <!-- Vario propietarios -->

        @if (!empty($facturaPersuasiva->data['propietarios']) && count($facturaPersuasiva->data['propietarios']) > 1)

        <table style="width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 6.5pt; border: 1px solid black;">
            <tr>
                <th style="width: 70%; padding: 3px; vertical-align: top; border: 1px solid black;">PROPIETARIO</th>
                <th style="width: 30%; padding: 3px; vertical-align: top; border: 1px solid black;">NO.DOCUMENTO</th>
            </tr>
            @foreach ($facturaPersuasiva->data['propietarios'] as $propietario)
            <tr>
                <td style="width: 70%; padding: 3px; vertical-align: top; border: 1px solid black;">{{ $propietario['nombre_propietario'] }}</td>
                <td style="width: 30%; padding: 3px; vertical-align: top; border: 1px solid black;">{{ $propietario['documento'] }}</td>
            </tr>
            @endforeach
        </table>

        @endif

        <!-- Info Table -->
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 8px;">
            <tr>
                <td style="width: 40%; padding: 3px; font-size: 8pt; font-weight: bold; vertical-align: top; border: 1px solid black;">
                    CEDULA CATASTRAL:<br>
                    <span class="text-black" style="font-weight: normal; font-size: 8pt;">{{ $facturaPersuasiva->data['codigo_catastro'] }}</span>
                </td>
                <td style="width: 30%; padding: 3px; font-size: 8pt; font-weight: bold; vertical-align: top; border: 1px solid black;">
                    MATRICULA INMOBILIARIA:<br>
                    <span class="text-black" style="font-weight: normal; font-size: 8pt;">{{ $facturaPersuasiva->data['matricula_inmobiliaria'] ?? 'N/A' }}</span>
                </td>
                <td style="width: 30%; padding: 3px; font-size: 8pt; font-weight: bold; vertical-align: top; border: 1px solid black;">
                    DIRECCION:<br>
                    <span class="text-black" style="font-weight: normal; font-size: 8pt;">{{ $facturaPersuasiva->data['direccion'] }}</span>
                </td>
            </tr>
            <tr>
                <td colspan="2" style="padding: 3px; font-size: 8pt; font-weight: bold; vertical-align: top; border: 1px solid black;">
                    SUJETO PASIVO Y/O RESPONSABLE:<br>
                    <span class="text-black" style="font-weight: normal; font-size: 8pt;">{{ $facturaPersuasiva->data['nombre_propietario'] }}</span>
                </td>
                <td style="padding: 3px; font-size: 8pt; font-weight: bold; vertical-align: top; border: 1px solid black;">
                    NIT/C.C.:<br>
                    <span class="text-black" style="font-weight: normal; font-size: 8pt;">{{ $facturaPersuasiva->data['documento'] }}</span>
                </td>
            </tr>
        </table>

        <!-- Main Data Table -->
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 5px; font-size: 7.2pt;">
            <thead>
                <tr class="bg-gray fw-bold" style="text-align: center;">
                    <th style="border: 1px solid black; padding: 3px 2px; width: 6%;">Vigencia</th>
                    <th style="border: 1px solid black; padding: 3px 2px; width: 14%;">Base Gravable<br>(Avalúo catastral)</th>
                    <th style="border: 1px solid black; padding: 3px 2px; width: 8%;">TarifaX1000</th>
                    <th style="border: 1px solid black; padding: 3px 2px; width: 10%;">Impuesto</th>
                    <th style="border: 1px solid black; padding: 3px 2px; width: 10%;">Interés<br>Impuesto</th>
                    <th style="border: 1px solid black; padding: 3px 2px; width: 10%;">CAR<br>(Sobretasa<br>Ambiental)</th>
                    <th style="border: 1px solid black; padding: 3px 2px; width: 10%;">Interés<br>CAR</th>
                    <th style="border: 1px solid black; padding: 3px 2px; width: 10%;">Sobretasa<br>Bomberil</th>
                    <th style="border: 1px solid black; padding: 3px 2px; width: 10%;">Interés<br>Sobretasa<br>Bomberil</th>
                    <th style="border: 1px solid black; padding: 3px 2px; width: 12%;">Total</th>
                </tr>
            </thead>
            <tbody>
                @php
                $totalImpuesto = 0;
                $totalInteresImpuesto = 0;
                $totalCAR = 0;
                $totalInteresCAR = 0;
                $totalBomberil = 0;
                $totalInteresBomberil = 0;
                $totalGeneral = 0;
                @endphp
                @foreach ($vigencias as $v)
                @php
                $impuestoVal = ($v['predial'] ?? 0) + ($v['predial_descuento'] ?? 0) + ($v['predial_descuento_intereses'] ?? 0) + ($v['bomberil_descuento_intereses'] ?? 0) + ($v['ambiental_descuento_intereses'] ?? 0);
                $interesImpuestoVal = $v['predial_intereses'] ?? 0;
                $carVal = $v['ambiental'] ?? 0;
                $interesCarVal = $v['ambiental_intereses'] ?? 0;
                $bomberilVal = $v['bomberil'] ?? 0;
                $interesBomberilVal = $v['bomberil_intereses'] ?? 0;
                $totalVal = $v['total_liquidacion'] ?? 0;

                $totalImpuesto += $impuestoVal;
                $totalInteresImpuesto += $interesImpuestoVal;
                $totalCAR += $carVal;
                $totalInteresCAR += $interesCarVal;
                $totalBomberil += $bomberilVal;
                $totalInteresBomberil += $interesBomberilVal;
                $totalGeneral += $totalVal;
                @endphp
                <tr class="text-black" style="text-align: right;">
                    <td style="border: 1px solid black; padding: 2px; text-align: center;">{{ $v['vigencia'] ?? '' }}</td>
                    <td style="border: 1px solid black; padding: 2px; white-space: nowrap;">{{ number_format($v['valor_avaluo'] ?? 0, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 2px; text-align: center;">{{ $v['tasa_por_mil'] ?? '' }}</td>
                    <td style="border: 1px solid black; padding: 2px; white-space: nowrap;">{{ number_format($impuestoVal, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 2px; white-space: nowrap;">{{ number_format($interesImpuestoVal, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 2px; white-space: nowrap;">{{ number_format($carVal, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 2px; white-space: nowrap;">{{ number_format($interesCarVal, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 2px; white-space: nowrap;">{{ number_format($bomberilVal, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 2px; white-space: nowrap;">{{ number_format($interesBomberilVal, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 2px; white-space: nowrap; font-weight: bold;">{{ number_format($totalVal, 0, '.', ',') }}</td>
                </tr>
                @endforeach
                <tr class="text-black fw-bold" style="text-align: right;">
                    <td colspan="3" style="border: 1px solid black; padding: 3px; text-align: center; color: black;">Total</td>
                    <td style="border: 1px solid black; padding: 3px; white-space: nowrap;">{{ number_format($totalImpuesto, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 3px; white-space: nowrap;">{{ number_format($totalInteresImpuesto, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 3px; white-space: nowrap;">{{ number_format($totalCAR, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 3px; white-space: nowrap;">{{ number_format($totalInteresCAR, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 3px; white-space: nowrap;">{{ number_format($totalBomberil, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 3px; white-space: nowrap;">{{ number_format($totalInteresBomberil, 0, '.', ',') }}</td>
                    <td style="border: 1px solid black; padding: 3px; white-space: nowrap;">{{ number_format($totalGeneral, 0, '.', ',') }}</td>
                </tr>
            </tbody>
        </table>

        <!-- Interests Disclaimer -->
        <p class="text-center fw-bold" style="font-size: 8pt; margin-top: 3px; margin-bottom: 8px;">
            Los intereses de mora se liquidarán hasta el momento del pago total, calculados de conformidad con las normas legales vigentes.
        </p>

        <!-- Recursos Section -->
        <div class="text-center fw-bold" style="font-size: 8pt; margin-top: 4px; margin-bottom: 4px;">RECURSOS</div>
        <p style="font-size: 9pt; text-align: justify; margin-bottom: 5px; line-height: 1.2;">
            Contra el presente acto de determinación procede el Recurso de Reconsideración, el cual deberá interponerse ante el Alcalde municipal, dentro de dos (2) los meses siguientes a su notificación, de conformidad con el artículo 333 y 334 del Acuerdo 025 de 2018 modificado por el Acuerdo 016 de 2020, en concordancia con el Artículo 720 del Estatuto Tributario Nacional, previo cumplimiento de los requisitos establecidos en el Artículo 722 del mismo reglado. Una vez en firme el presente acto administrativo presta merito ejecutivo.
        </p>

        <!-- Constancia de Notificación Section -->
        <div class="text-center fw-bold" style="font-size: 8pt; margin-top: 4px; margin-bottom: 4px;">CONSTANCIA DE NOTIFICACION</div>
        <p style="font-size: 9pt; text-align: justify; margin-bottom: 5px; line-height: 1.2;">
            La notificación de la factura se realiza mediante inserción en la página web de la Alcaldía de {{ str_ireplace('Municipio de ', '', tenant()->nombre) }} ({{ tenant()->departamento ?? 'Meta' }}) <span style="font-style: italic; text-decoration: underline; color: blue;">{{ tenant()->pagina }}</span> y, simultáneamente, con la publicación en medios físicos en el registro, cartelera o lugar visible de la Secretaria Financiera - Alcaldía Municipal, en virtud a lo dispuesto en el artículo 69 de la Ley 1111 de 2006, modificado por el artículo 58 de la Ley 1430 de 2010, posteriormente modificada por el artículo 354 Ley 1819 de 2016 y artículo 26 del Acuerdo 025 de 2018.
        </p>

        <!-- Notifíquese... Section -->
        <div class="text-center fw-bold" style="font-size: 8pt; margin-top: 5px; margin-bottom: 4px;">NOTIFIQUESE, PUBLIQUESE Y CUMPLASE</div>
        <p style="font-size: 8pt; margin-bottom: 18px;">
            Dada en el municipio de {{ str_ireplace('Municipio de ', '', tenant()->nombre) }} ({{ tenant()->departamento ?? 'Meta' }}), a los <span class="text-black">{{ $date->day }}</span> días del mes de <span class="text-black">{{ strtolower($months[$date->month]) }}</span> de <span class="text-black">{{ $date->year }}</span>.
        </p>

        <!-- Signature Section -->
        <div class="text-center" style="margin-top: 5px; margin-bottom: 10px;">
            @if(tenant()->firma)
            <div style="margin-bottom: -80px;">
                <img src="data:image/png;base64,{{ tenant()->firma }}" height="200" width="400" alt="Firma">
            </div>
            @endif
            <div class="fw-bold" style="font-size: 9pt;">{{ strtoupper($tesoParametros->nombreteso ?? 'DIANA MILENA CELIS HERNANDEZ') }}</div>
            <div style="font-size: 8pt;">Secretaria Financiera-Municipio {{ str_ireplace('Municipio de ', '', tenant()->nombre) }}-{{ tenant()->departamento ?? 'Meta' }}</div>
        </div>

        <!-- Bottom Disclaimer -->
        <p class="text-center" style="font-size: 7.2pt; margin-top: 5px; margin-bottom: 5px;">
            De conformidad con el Decreto 2150 de 1995 y la Resolución No.24 de 12 de agosto de 2026, la firma mecánica aquí plasmada tiene validez para todos los efectos legales.
        </p>

        <footer style="position: fixed; bottom: 0; left: 0; right: 0; height: auto;">
            <!-- Bottom Table -->
            <table style="width: 100%; border-collapse: collapse; margin-top: 5px; margin-bottom: 5px; font-size: 6.8pt; border: 1px solid black;">
                <thead>
                    <tr class="bg-gray fw-bold" style="text-align: center;">
                        <th style="border: 1px solid black; padding: 2px; width: 40%;">Nombres y apellidos completos</th>
                        <th style="border: 1px solid black; padding: 2px; width: 30%;">Cargo</th>
                        <th style="border: 1px solid black; padding: 2px; width: 30%;">Firma</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td style="border: 1px solid black; padding: 2px;">
                            <span class="fw-bold">Proyecto:</span>Adriana Maria Rodriguez P.
                        </td>
                        <td style="border: 1px solid black; padding: 2px;">O.P.S No 116 de 2026</td>
                        <td style="border: 1px solid black; padding: 2px;"></td>
                    </tr>
                    <tr>
                        <td style="border: 1px solid black; padding: 2px;">
                            <span class="fw-bold">Revisó:</span> Diego Andrés Aguilar
                        </td>
                        <td style="border: 1px solid black; padding: 2px;">Asesor Tributario</td>
                        <td style="border: 1px solid black; padding: 2px;"></td>
                    </tr>
                    <tr>
                        <td style="border: 1px solid black; padding: 2px;">
                            <span class="fw-bold">Aprobó:</span> Diana Milena Celis Hernández
                        </td>
                        <td style="border: 1px solid black; padding: 2px;">Secretaria Financiera</td>
                        <td style="border: 1px solid black; padding: 2px;"></td>
                    </tr>
                </tbody>
            </table>

            <!-- Bottom Footer Info -->

            <div class="text-center" style="font-size: 7.2pt; margin-top: 5px; line-height: 1.25;">
                {{ tenant()->direccion }} Código Postal: 504041<br>
                URL: <span style="color: blue; text-decoration: underline;">{{ tenant()->pagina }}</span> E-mail: <span style="color: blue; text-decoration: underline;">{{ tenant()->correo }}</span>
            </div>
        </footer>

    </body>

    </html>