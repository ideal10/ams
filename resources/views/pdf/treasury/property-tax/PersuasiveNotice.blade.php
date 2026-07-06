<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: A4;
            margin: 32mm 20mm 22mm 20mm;
        }

        * { box-sizing: border-box; }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10pt;
            color: #03071E;
            margin: 0;
            padding: 0;
        }

        @unless($is_word ?? false)
        #page-header {
            position: fixed;
            top: -26mm;
            left: 0;
            right: 0;
            height: 24mm;
            border-bottom: 1.5pt solid #E05A10;
            padding-bottom: 4pt;
        }
        @endunless

        @if($is_word ?? false)
        #page-header {
            border-bottom: 1.5pt solid #E05A10;
            padding-bottom: 4pt;
            margin-bottom: 12pt;
        }
        @endif

        #page-header .title {
            font-size: 12pt;
            font-weight: bold;
            color: #E05A10;
            display: block;
        }
        #page-header .header-right {
            float: right;
            text-align: right;
            font-size: 7.5pt;
            color: #6D6A75;
        }

        h2 {
            font-size: 11pt;
            text-transform: uppercase;
            border-bottom: 0.5pt solid #E05A10;
            padding-bottom: 4pt;
            margin-top: 24pt;
            color: #E05A10;
        }

        p { line-height: 1.5; margin: 8pt 0; }

        table.detail-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10pt 0;
        }
        table.detail-table thead th {
            background: #E05A10;
            color: #fff;
            padding: 3pt 5pt;
            text-align: left;
            font-size: 8pt;
        }
        table.detail-table tbody td {
            padding: 2.5pt 5pt;
            border-bottom: 0.5pt solid #ddd;
            font-size: 8.5pt;
        }
        table.detail-table tfoot th {
            padding: 3pt 5pt;
            background: #fff3ee;
            border-top: 1pt solid #E05A10;
            font-size: 9pt;
        }

        .clearfix:after { content: ""; display: table; clear: both; }
    </style>
</head>
<body>
    <div id="page-header" class="clearfix">
        <div class="header-right">
            Fecha de la factura: {{ $notice->notice_date?->format('d/m/Y') }}<br>
            Generada el {{ $notice->created_at?->format('d/m/Y H:i') }}
        </div>
        <span class="title">Factura Persuasiva #{{ $notice->consecutive }}</span>
        <span style="font-size: 8pt; color: #6D6A75; display: block;">{{ $property->cadastral_code }}</span>
    </div>

    <h2>Cobro Persuasivo — Impuesto Predial Unificado</h2>

    <p>
        Señor(a) contribuyente
        <strong>{{ $main_owner?->name ?? '—' }}</strong>
        ({{ $main_owner ? ($main_owner->identification_type?->value.' '.$main_owner->identification_number) : '—' }}),
        propietario(a) y/o poseedor(a) del predio identificado con código catastral
        <strong>{{ $property->cadastral_code }}</strong>
        @if ($property->registration_number)
            y matrícula inmobiliaria <strong>{{ $property->registration_number }}</strong>
        @endif
        ubicado en <strong>{{ $latest_record?->address ?? '—' }}</strong>:
    </p>

    <p>
        En ejercicio de la gestión de cobro persuasivo prevista en la Ley 1066 de 2006 y en el
        Estatuto Tributario, de manera atenta lo(a) invitamos a ponerse al día con las
        obligaciones del Impuesto Predial Unificado correspondientes a las vigencias
        <strong>{{ implode(', ', $notice->years ?? []) }}</strong>, cuyo detalle se relaciona
        a continuación:
    </p>

    <table class="detail-table">
        <thead>
            <tr>
                <th>Vigencia</th>
                <th>Concepto</th>
                <th>Valor</th>
                <th>Intereses</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($notice->assessments->sortBy('fiscal_year') as $assessment)
                @foreach ($assessment->details as $detail)
                    <tr>
                        <td>{{ $assessment->fiscal_year }}</td>
                        <td>{{ ['property' => 'Predial', 'fire_department' => 'Bomberos', 'environmental' => 'Ambiental', 'street_lighting' => 'Alumbrado público'][$detail->type] ?? $detail->type }}</td>
                        <td>${{ number_format($detail->value, 0, ',', '.') }}</td>
                        <td>${{ number_format($detail->interest ?? 0, 0, ',', '.') }}</td>
                        <td>${{ number_format($detail->total, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4">Total a pagar</th>
                <th>${{ number_format($notice->amount, 0, ',', '.') }}</th>
            </tr>
        </tfoot>
    </table>

    @if ($notice->administrative_charge)
        <p>Incluye gastos administrativos por ${{ number_format($notice->administrative_charge, 0, ',', '.') }}.</p>
    @endif

    <p>
        El no pago oportuno de estas obligaciones dará lugar al inicio del proceso de cobro
        coactivo, con los costos y medidas cautelares que ello implica. Lo(a) invitamos a
        acercarse a la Secretaría de Hacienda / Tesorería Municipal para obtener su factura
        oficial de pago o acordar facilidades de pago.
    </p>

    <p>Cordialmente,</p>

    <br><br>
    <p>
        _______________________________<br>
        Tesorería Municipal
    </p>
</body>
</html>
