{{--
    Persuasive invoice calculation table — deliberately separate from
    pdf.treasury.partials.liquidation-table: this document groups
    bomberil+ambiental into one "SOBRETASA BOMBERIL" column, has no alumbrado
    column, groups all discount types into one "DESCUENTO" column, and adds
    the "AÑOS ANTERIORES" collapsed prior-years row unique to PersuasiveInvoice
    — different aggregations from the shared per-vigencia partial, not a
    trimmed-down copy of it.

    Parameters:
    - \Illuminate\Support\Collection $assessments
    - \App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice $invoice
    - int $grand_total
--}}
@php
    use App\Private\Support\Money\MoneyFactory;
@endphp
<table class="body-table">
    <tr>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:6%;">AÑO</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:9%;">CONCEPTO</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:14%;">AVALÚO</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:9%;">TARIFA</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:14%;">IMPUESTO PREDIAL</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:11%;">INTERÉS</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:14%;">SOBRETASA BOMBERIL</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:10%;">DESCUENTO</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:13%;">VALOR TOTAL</th>
    </tr>
    <tbody>
        @foreach($assessments as $assessment)
            @php
                $propertyDetail = $assessment->property_detail;
                $fireDetail = $assessment->fire_department_detail;
                $environmentalDetail = $assessment->environmental_detail;

                $grossPredial = ($propertyDetail?->net_amount ?? MoneyFactory::zero())
                    ->add($propertyDetail?->incentive_discount ?? MoneyFactory::zero())
                    ->add($propertyDetail?->interest_discount ?? MoneyFactory::zero())
                    ->add($fireDetail?->interest_discount ?? MoneyFactory::zero())
                    ->add($environmentalDetail?->interest_discount ?? MoneyFactory::zero());

                $sobretasa = ($fireDetail?->net_amount ?? MoneyFactory::zero())
                    ->add($fireDetail?->interest ?? MoneyFactory::zero())
                    ->add($environmentalDetail?->net_amount ?? MoneyFactory::zero())
                    ->add($environmentalDetail?->interest ?? MoneyFactory::zero());

                $descuento = ($propertyDetail?->incentive_discount ?? MoneyFactory::zero())
                    ->add($propertyDetail?->interest_discount ?? MoneyFactory::zero())
                    ->add($fireDetail?->interest_discount ?? MoneyFactory::zero())
                    ->add($environmentalDetail?->interest_discount ?? MoneyFactory::zero());
            @endphp
            <tr>
                <td class="fs-s-1 text-center">{{ $assessment->fiscal_year }}</td>
                <td class="fs-s-1 text-center">PREDIAL</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($assessment->record?->appraisal_value ?? MoneyFactory::zero()), 0, thousands_separator: '.') }}</td>
                <td class="fs-s-1 text-center">{{ \App\Private\Support\Treasury\PropertyTax\PropertyRateDisplay::forDetail($propertyDetail, $assessment->record) }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($grossPredial), 0, thousands_separator: '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($propertyDetail?->interest ?? MoneyFactory::zero()), 0, thousands_separator: '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($sobretasa), 0, thousands_separator: '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">{{ $descuento->isPositive() ? '$'.number_format(MoneyFactory::toWholeUnitDecimalString($descuento), 0, thousands_separator: '.') : '' }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($assessment->total), 0, thousands_separator: '.') }}</td>
            </tr>
        @endforeach

        @if($invoice->prior_years_amount !== null)
            <tr>
                <td class="fs-s-1 text-center">
                    {{ $invoice->prior_years_from }}
                    @if($invoice->prior_years_from !== $invoice->prior_years_to)
                        – {{ $invoice->prior_years_to }}
                    @endif
                </td>
                <td class="fs-s-1 fw-bold text-center">AÑOS<br>ANTERIORES</td>
                <td class="fs-s-1"></td>
                <td class="fs-s-1"></td>
                <td class="fs-s-1" style="white-space: nowrap;">
                    @if($invoice->prior_years_predial !== null)
                        ${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_predial), 0, thousands_separator: '.') }}
                    @endif
                </td>
                <td class="fs-s-1" style="white-space: nowrap;">
                    @if($invoice->prior_years_interest !== null)
                        ${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_interest), 0, thousands_separator: '.') }}
                    @endif
                </td>
                <td class="fs-s-1" style="white-space: nowrap;">
                    @if($invoice->prior_years_sobretasa !== null)
                        ${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_sobretasa), 0, thousands_separator: '.') }}
                    @endif
                </td>
                <td class="fs-s-1" style="white-space: nowrap;">
                    @if($invoice->prior_years_descuento !== null && $invoice->prior_years_descuento->isPositive())
                        ${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_descuento), 0, thousands_separator: '.') }}
                    @endif
                </td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_amount), 0, thousands_separator: '.') }}</td>
            </tr>
        @endif

        <tr>
            <td class="fs-0 fw-bold text-right" colspan="8">TOTAL</td>
            <td class="fs-0 fw-bold" style="white-space: nowrap;">${{ number_format($grand_total, 0, thousands_separator: '.') }}</td>
        </tr>
    </tbody>
</table>
