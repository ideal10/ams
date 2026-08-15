{{--
    v0.1-style wide liquidation table (one row per vigencia / assessment).

    Parameters:
    - iterable<\App\Private\Models\Treasury\PropertyTax\Assessment> $assessments
    - array $flags       Column flags from AssessmentLiquidationTable::flags().
    - array|null $totals Optional column totals; renders the v0.1 "Total" row.
--}}
<table class="border-none body-table">
    <tr class="bg-primary p-1">
        <th class="fs-0">Vigencia</th>
        <th class="fs-0">Avaluo</th>
        <th class="fs-0">Tasa</th>
        @if($flags['descuento_incentivo'])
            <th class="fs-0">Valor<br>Predial</th>
            <th class="fs-0">Descuento<br>Incentivo</th>
        @endif
        <th class="fs-0">Recaudo<br>Predial</th>
        <th class="fs-0">Intereses<br>Predial</th>
        @if($flags['descuento_interes'])
            <th class="fs-0">Descuento <br> Intereses Predial</th>
        @endif
        @if($flags['bomberil'])
            <th class="fs-0">Sobretasa bomberil</th>
        @endif
        @if($flags['ambiental'])
            <th class="fs-0">Sobretasa ambiental</th>
        @endif
        @if($flags['alumbrado'])
            <th class="fs-0">Alumbrado</th>
        @endif
        <th class="fs-0">Intereses<br>Sobretasas (Bom. + Amb.)</th>
        <th class="fs-0">Total</th>
    </tr>
    <tbody>
        @foreach($assessments as $assessment)
            @php
                $propertyDetail = $assessment->property_detail;
                $grossPredial = ($propertyDetail?->net_amount ?? \App\Private\Support\Money\MoneyFactory::zero())
                    ->add($propertyDetail?->incentive_discount ?? \App\Private\Support\Money\MoneyFactory::zero());
            @endphp
            <tr>
                <td class="fs-s-1">{{ $assessment->fiscal_year }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($assessment->record?->appraisal_value ?? \App\Private\Support\Money\MoneyFactory::zero()), 0, ',', '.') }} </td>
                <td class="fs-s-1">{{ \App\Private\Support\Treasury\PropertyTax\PropertyRateDisplay::forDetail($propertyDetail, $assessment->record) }}</td>
                @if($flags['descuento_incentivo'])
                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($grossPredial), 0, ',', '.') }} </td>
                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($propertyDetail?->incentive_discount ?? \App\Private\Support\Money\MoneyFactory::zero()), 0, ',', '.') }}</td>
                @endif
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($propertyDetail?->net_amount ?? \App\Private\Support\Money\MoneyFactory::zero()), 0, ',', '.') }}  </td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($propertyDetail?->interest ?? \App\Private\Support\Money\MoneyFactory::zero()), 0, ',', '.') }}</td>
                @if($flags['descuento_interes'])
                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($propertyDetail?->interest_discount ?? \App\Private\Support\Money\MoneyFactory::zero()), 0, ',', '.') }}</td>
                @endif
                @if($flags['bomberil'])
                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($assessment->fire_department_detail?->net_amount ?? \App\Private\Support\Money\MoneyFactory::zero()), 0, ',', '.') }}</td>
                @endif
                @if($flags['ambiental'])
                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($assessment->environmental_detail?->net_amount ?? \App\Private\Support\Money\MoneyFactory::zero()), 0, ',', '.') }}</td>
                @endif
                @if($flags['alumbrado'])
                    <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($assessment->street_lighting_detail?->net_amount ?? \App\Private\Support\Money\MoneyFactory::zero()), 0, ',', '.') }}</td>
                @endif
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($assessment->surcharge_interest), 0, ',', '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($assessment->total), 0, ',', '.') }}</td>
            </tr>
        @endforeach

        @isset($totals)
            <tr>
                <td class="fs-0 bg-primary fw-bold content-center" colspan="3">
                    Total
                </td>
                @if($flags['descuento_incentivo'])
                    <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['predial']->add($totals['predial_descuento'])), 0, ',', '.') }}</td>
                    <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['predial_descuento']), 0, ',', '.') }}</td>
                @endif
                <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['predial']), 0, ',', '.') }}</td>
                <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['predial_intereses']), 0, ',', '.') }}</td>
                @if($flags['descuento_interes'])
                    <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['predial_descuento_intereses']), 0, ',', '.') }}</td>
                @endif
                @if($flags['bomberil'])
                    <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['bomberil']), 0, ',', '.') }}</td>
                @endif
                @if($flags['ambiental'])
                    <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['ambiental']), 0, ',', '.') }}</td>
                @endif
                @if($flags['alumbrado'])
                    <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['alumbrado']), 0, ',', '.') }}</td>
                @endif
                <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['sobretasas_intereses']), 0, ',', '.') }}</td>
                <td class="fs-0">${{ number_format(\App\Private\Support\Money\MoneyFactory::toWholeUnitDecimalString($totals['total']), 0, ',', '.') }}</td>
            </tr>
        @endisset
    </tbody>
</table>
