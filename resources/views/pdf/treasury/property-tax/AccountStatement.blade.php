<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: A4;
            margin: 32mm 15mm 22mm 15mm;
        }

        * { box-sizing: border-box; }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9pt;
            color: #03071E;
            margin: 0;
            padding: 0;
        }

        /* Repeating page header via fixed positioning */
        #page-header {
            position: fixed;
            top: -26mm;
            left: 0;
            right: 0;
            height: 24mm;
            border-bottom: 1.5pt solid #1A73E8;
            padding-bottom: 4pt;
        }
        #page-header .title {
            font-size: 12pt;
            font-weight: bold;
            color: #1A73E8;
            display: block;
        }
        #page-header .subtitle {
            font-size: 7.5pt;
            color: #6D6A75;
            display: block;
        }
        #page-header .header-right {
            float: right;
            text-align: right;
            font-size: 7.5pt;
            color: #6D6A75;
        }

        /* Repeating page footer */
        #page-footer {
            position: fixed;
            bottom: -16mm;
            left: 0;
            right: 0;
            height: 14mm;
            border-top: 0.5pt solid #ddd;
            padding-top: 3pt;
            font-size: 7pt;
            color: #6D6A75;
        }
        #page-footer .footer-left { float: left; }
        #page-footer .footer-right { float: right; }

        /* Meta block using table for two-column layout */
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 8pt; }
        .meta-table td { vertical-align: top; width: 50%; padding: 0 6pt 0 0; }
        dl { margin: 0; }
        dt { font-weight: bold; color: #6D6A75; font-size: 7.5pt; }
        dd { margin: 0 0 3pt 0; font-size: 8pt; }

        /* Property info block: owner + area in a bordered box */
        .property-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10pt;
            border: 0.5pt solid #ddd;
        }
        .property-info td {
            padding: 3pt 5pt;
            font-size: 7.5pt;
            vertical-align: top;
            border-right: 0.5pt solid #ddd;
        }
        .property-info td:last-child { border-right: none; }
        .property-info .info-label {
            font-weight: bold;
            color: #6D6A75;
            display: block;
            font-size: 7pt;
        }

        /* Assessment tables */
        table.assessment { width: 100%; border-collapse: collapse; margin-top: 10pt; }
        table.assessment thead th {
            background: #1A73E8;
            color: #fff;
            padding: 3pt 5pt;
            text-align: left;
            font-size: 7.5pt;
        }
        table.assessment tbody td {
            padding: 2.5pt 5pt;
            border-bottom: 0.5pt solid #ddd;
            font-size: 7.5pt;
        }
        table.assessment tfoot td {
            padding: 3pt 5pt;
            font-weight: bold;
            background: #eaf1ff;
            border-top: 1pt solid #1A73E8;
            font-size: 7.5pt;
        }

        .summary {
            margin-top: 16pt;
            border-top: 1pt solid #ccc;
            padding-top: 8pt;
            text-align: right;
        }
        .grand-total { font-size: 11pt; font-weight: bold; color: #1A73E8; }
        .valid-until { font-size: 7pt; color: #6D6A75; }

        .clearfix:after { content: ""; display: table; clear: both; }
    </style>
</head>
<body>

    <div id="page-header" class="clearfix">
        <div class="header-right">
            Estado #{{ $account_statement->consecutive }}<br>
            {{ $property->cadastral_code }}
        </div>
        <span class="title">Estado de Cuenta Predial</span>
        <span class="subtitle">Impuesto Predial Unificado</span>
    </div>

    <div id="page-footer" class="clearfix">
        <span class="footer-left">
            Estado #{{ $account_statement->consecutive }} — {{ $property->cadastral_code }}
        </span>
        <span class="footer-right">
            Válido hasta {{ $account_statement->valid_before?->format('d/m/Y') }}
        </span>
    </div>

    <table class="meta-table">
        <tr>
            <td>
                <dl>
                    <dt>Código catastral</dt>
                    <dd>{{ $property->cadastral_code }}</dd>
                    @if($property->registration_number)
                        <dt>No. matrícula</dt>
                        <dd>{{ $property->registration_number }}</dd>
                    @endif
                    @if($property->latest_record?->address)
                        <dt>Dirección</dt>
                        <dd>{{ $property->latest_record->address }}</dd>
                    @endif
                </dl>
            </td>
            <td>
                <dl>
                    <dt>Consecutivo</dt>
                    <dd>#{{ $account_statement->consecutive }}</dd>
                    <dt>Vigencias</dt>
                    <dd>{{ implode(', ', $account_statement->years ?? []) }}</dd>
                    <dt>Válido hasta</dt>
                    <dd>{{ $account_statement->valid_before?->format('d/m/Y') }}</dd>
                    <dt>Generado</dt>
                    <dd>{{ $account_statement->created_at?->format('d/m/Y H:i') }}</dd>
                </dl>
            </td>
        </tr>
    </table>

    <table class="property-info">
        <tr>
            <td style="width: 40%">
                <span class="info-label">Propietario</span>
                {{ $property->latest_main_owner?->name ?? '—' }}
            </td>
            <td style="width: 25%">
                <span class="info-label">Identificación</span>
                {{ $property->latest_main_owner ? (($property->latest_main_owner->identification_type ? strtoupper($property->latest_main_owner->identification_type->value) . ' ' : '') . $property->latest_main_owner->identification_number) : '—' }}
            </td>
            <td style="width: 20%">
                <span class="info-label">Área del terreno</span>
                @if($property->latest_record?->hectares || $property->latest_record?->square_meters)
                    {{ $property->latest_record->hectares ? number_format($property->latest_record->hectares, 4) . ' Ha' : '' }}
                    {{ $property->latest_record->square_meters ? '— ' . number_format($property->latest_record->square_meters, 2) . ' m²' : '' }}
                @else
                    —
                @endif
            </td>
            <td style="width: 15%">
                <span class="info-label">Área construida</span>
                {{ $property->latest_record?->built_area ? number_format($property->latest_record->built_area, 2) . ' m²' : '—' }}
            </td>
        </tr>
    </table>

    @foreach($account_statement->assessments as $assessment)
        <table class="assessment">
            <thead>
                <tr>
                    <th colspan="6">
                        Liquidación — Vigencia {{ $assessment->fiscal_year }}
                        @if($assessment->record?->appraisal_value)
                            &nbsp;&nbsp;|&nbsp;&nbsp; Avalúo: ${{ number_format($assessment->record->appraisal_value, 0, ',', '.') }}
                        @endif
                    </th>
                </tr>
                <tr>
                    <th>Concepto</th>
                    <th>Valor bruto</th>
                    <th>Valor</th>
                    <th>Dto. incentivo</th>
                    <th>Interés</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($assessment->details as $detail)
                    <tr>
                        <td>{{ ['property' => 'Predial', 'fire_department' => 'Bomberos', 'environmental' => 'Ambiental', 'street_lighting' => 'Alumbrado público'][$detail->type] ?? $detail->type }}</td>
                        <td>{{ number_format($detail->gross_value ?? 0, 0, ',', '.') }}</td>
                        <td>{{ number_format($detail->value, 0, ',', '.') }}</td>
                        <td>{{ number_format($detail->incentive_discount ?? 0, 0, ',', '.') }}</td>
                        <td>{{ number_format($detail->interest ?? 0, 0, ',', '.') }}</td>
                        <td>{{ number_format($detail->total, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Subtotal vigencia {{ $assessment->fiscal_year }}</td>
                    <td>{{ number_format($assessment->total_incentive_discount, 0, ',', '.') }}</td>
                    <td>{{ number_format($assessment->total_interest, 0, ',', '.') }}</td>
                    <td>{{ number_format($assessment->total, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    @endforeach

    <div class="summary">
        @if($account_statement->administrative_charge)
            <p style="margin:0 0 3pt;">Cargo administrativo: <strong>{{ number_format($account_statement->administrative_charge, 0, ',', '.') }}</strong></p>
        @endif
        <p class="grand-total">Total: {{ number_format($account_statement->assessments->sum('total'), 0, ',', '.') }}</p>
        <p class="valid-until">Válido hasta {{ $account_statement->valid_before?->format('d/m/Y') }}</p>
    </div>

</body>
</html>
