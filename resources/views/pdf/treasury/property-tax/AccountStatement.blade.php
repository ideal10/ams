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
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 12pt; }
        .meta-table td { vertical-align: top; width: 50%; padding: 0 6pt 0 0; }
        dl { margin: 0; }
        dt { font-weight: bold; color: #6D6A75; font-size: 7.5pt; }
        dd { margin: 0 0 3pt 0; font-size: 8pt; }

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
            {{ $property->chip ?? $property->id }}
        </div>
        <span class="title">Estado de Cuenta Predial</span>
        <span class="subtitle">Impuesto Predial Unificado</span>
    </div>

    <div id="page-footer" class="clearfix">
        <span class="footer-left">
            Estado #{{ $account_statement->consecutive }} — {{ $property->chip ?? $property->id }}
        </span>
        <span class="footer-right">
            Válido hasta {{ $account_statement->valid_before?->format('d/m/Y') }}
        </span>
    </div>

    <table class="meta-table">
        <tr>
            <td>
                <dl>
                    <dt>Predio</dt>
                    <dd>{{ $property->chip ?? $property->id }}</dd>
                    @if($property->address)
                        <dt>Dirección</dt>
                        <dd>{{ $property->address }}</dd>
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

    @foreach($account_statement->assessments as $assessment)
        <table class="assessment">
            <thead>
                <tr><th colspan="6">Liquidación — Vigencia {{ $assessment->fiscal_year }}</th></tr>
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
