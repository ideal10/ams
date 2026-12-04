{{--
    Liquidation table, one row per vigencia / assessment, in the document
    palette. Same columns and values as the v0.1 table it replaces.

    Parameters:
    - iterable<\App\Office\Models\Treasury\PropertyTax\Assessment> $assessments
    - array $flags       Column flags from AssessmentLiquidationTable::flags().
    - array|null $totals Optional column totals; renders the "Total" row.
--}}
@php
    use App\Office\Support\Money\MoneyFactory;
    use App\Office\Support\Treasury\PropertyTax\PropertyRateDisplay;

    $money = fn ($value): string => '$'.number_format(MoneyFactory::toWholeUnitDecimalString($value ?? MoneyFactory::zero()), 0, ',', '.');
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
                $propertyDetail = $assessment->property_detail;
                $grossPredial = ($propertyDetail?->net_amount ?? MoneyFactory::zero())
                    ->add($propertyDetail?->incentive_discount ?? MoneyFactory::zero());
            @endphp
            <tr>
                <td class="doc-center">{{ $assessment->fiscal_year }}</td>
                <td class="doc-money">{{ $money($assessment->record?->appraisal_value) }}</td>
                <td class="doc-center">{{ PropertyRateDisplay::forDetail($propertyDetail, $assessment->record) }}</td>
                @if($flags['descuento_incentivo'])
                    <td class="doc-money">{{ $money($grossPredial) }}</td>
                    <td class="doc-money">{{ $money($propertyDetail?->incentive_discount) }}</td>
                @endif
                <td class="doc-money">{{ $money($propertyDetail?->net_amount) }}</td>
                <td class="doc-money">{{ $money($propertyDetail?->interest) }}</td>
                @if($flags['descuento_interes'])
                    <td class="doc-money">{{ $money($propertyDetail?->interest_discount) }}</td>
                @endif
                @if($flags['bomberil'])
                    <td class="doc-money">{{ $money($assessment->fire_department_detail?->net_amount) }}</td>
                @endif
                @if($flags['ambiental'])
                    <td class="doc-money">{{ $money($assessment->environmental_detail?->net_amount) }}</td>
                @endif
                @if($flags['alumbrado'])
                    <td class="doc-money">{{ $money($assessment->street_lighting_detail?->net_amount) }}</td>
                @endif
                <td class="doc-money">{{ $money($assessment->surcharge_interest) }}</td>
                <td class="doc-money doc-bold">{{ $money($assessment->total) }}</td>
            </tr>
        @endforeach

        @isset($totals)
            <tr class="doc-totals">
                <td class="doc-right" colspan="3">TOTAL</td>
                @if($flags['descuento_incentivo'])
                    <td class="doc-money">{{ $money($totals['predial']->add($totals['predial_descuento'])) }}</td>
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
