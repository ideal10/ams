{{--
    Liquidation table, one row per vigencia / assessment, in the document
    palette. Same columns and values as the v0.1 table it replaces.

    Parameters:
    - iterable<\App\Office\Models\Treasury\PropertyTax\Assessment> $assessments
    - array $flags       Column flags from AssessmentLiquidationTable::flags().
    - array $rows        What each fiscal year charges, from AssessmentLiquidationTable::rows().
    - array|null $totals Optional column totals; renders the "Total" row.
--}}
@php
    use App\Office\Support\Treasury\PropertyTax\PropertyRateDisplay;

    $money = fn (int $value): string => '$'.number_format($value, 0, ',', '.');
@endphp
<table class="doc-table">
    <thead>
        <tr>
            <th>Vigencia</th>
            <th>Avalúo</th>
            <th>Tasa</th>
            @if($flags['descuento_incentivo'])
                <th>Valor<br>Predial</th>
                <th>Descuento<br>Incentivo</th>
            @endif
            <th>Recaudo<br>Predial</th>
            <th>Intereses<br>Predial</th>
            @if($flags['descuento_interes'])
                <th>Descuento<br>Intereses Predial</th>
            @endif
            @if($flags['bomberil'])
                <th>Sobretasa<br>bomberil</th>
            @endif
            @if($flags['ambiental'])
                <th>Sobretasa<br>ambiental</th>
            @endif
            @if($flags['alumbrado'])
                <th>Alumbrado</th>
            @endif
            <th>Intereses Sobretasas<br>(Bom. + Amb.)</th>
            <th>Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach($assessments as $assessment)
            @php
                $row = $rows[(int) $assessment->fiscal_year];
            @endphp
            <tr>
                <td class="doc-center">{{ $assessment->fiscal_year }}</td>
                <td class="doc-money">{{ $money($row['avaluo']) }}</td>
                <td class="doc-center">{{ PropertyRateDisplay::forDetail($assessment->property_detail, $assessment->record) }}</td>
                @if($flags['descuento_incentivo'])
                    <td class="doc-money">{{ $money($row['predial_bruto']) }}</td>
                    <td class="doc-money">{{ $money($row['predial_descuento']) }}</td>
                @endif
                <td class="doc-money">{{ $money($row['predial']) }}</td>
                <td class="doc-money">{{ $money($row['predial_intereses']) }}</td>
                @if($flags['descuento_interes'])
                    <td class="doc-money">{{ $money($row['predial_descuento_intereses']) }}</td>
                @endif
                @if($flags['bomberil'])
                    <td class="doc-money">{{ $money($row['bomberil']) }}</td>
                @endif
                @if($flags['ambiental'])
                    <td class="doc-money">{{ $money($row['ambiental']) }}</td>
                @endif
                @if($flags['alumbrado'])
                    <td class="doc-money">{{ $money($row['alumbrado']) }}</td>
                @endif
                <td class="doc-money">{{ $money($row['sobretasas_intereses']) }}</td>
                <td class="doc-money doc-bold">{{ $money($row['total']) }}</td>
            </tr>
        @endforeach

        @isset($totals)
            <tr class="doc-totals">
                <td class="doc-right" colspan="3">TOTAL</td>
                @if($flags['descuento_incentivo'])
                    <td class="doc-money">{{ $money($totals['predial_bruto']) }}</td>
                    <td class="doc-money">{{ $money($totals['predial_descuento']) }}</td>
                @endif
                <td class="doc-money">{{ $money($totals['predial']) }}</td>
                <td class="doc-money">{{ $money($totals['predial_intereses']) }}</td>
                @if($flags['descuento_interes'])
                    <td class="doc-money">{{ $money($totals['predial_descuento_intereses']) }}</td>
                @endif
                @if($flags['bomberil'])
                    <td class="doc-money">{{ $money($totals['bomberil']) }}</td>
                @endif
                @if($flags['ambiental'])
                    <td class="doc-money">{{ $money($totals['ambiental']) }}</td>
                @endif
                @if($flags['alumbrado'])
                    <td class="doc-money">{{ $money($totals['alumbrado']) }}</td>
                @endif
                <td class="doc-money">{{ $money($totals['sobretasas_intereses']) }}</td>
                <td class="doc-money">{{ $money($totals['total']) }}</td>
            </tr>
        @endisset
    </tbody>
</table>
