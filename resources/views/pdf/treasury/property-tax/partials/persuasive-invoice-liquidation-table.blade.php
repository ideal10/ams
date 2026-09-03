{{--
    Persuasive invoice calculation table — deliberately separate from
    pdf.treasury.partials.liquidation-table: this document groups
    bomberil+ambiental into one "SOBRETASA BOMBERIL" column, has no alumbrado
    column, has no discount column at all, and adds a collapsed prior-years
    total row below the grand total, unique to PersuasiveInvoice — different
    aggregations from the shared per-vigencia partial, not a trimmed-down copy
    of it.

    The prior-years row only shows the collapsed total (not per-concept
    amounts) labeled with the billing years of the previous generation. Those
    years aren't stored anywhere, so they're derived from this invoice's own
    generation->from_year minus 2/1 — the row is skipped entirely when that
    can't be resolved (no generation, or a generation without from_year).

    Parameters:
    - \Illuminate\Support\Collection $assessments
    - \App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice $invoice
    - int $grand_total
--}}
@php
    use App\Private\Support\Money\MoneyFactory;

    $priorYearsFromYear = $invoice->generation?->from_year;
@endphp
<table class="body-table">
    <tr>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:7%;">AÑO</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:10%;">CONCEPTO</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:16%;">AVALÚO</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:10%;">TARIFA</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:16%;">IMPUESTO PREDIAL</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:12%;">INTERÉS</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:15%;">SOBRETASA BOMBERIL</th>
        <th class="fw-bold fs-0 bg-gray text-center" style="width:14%;">VALOR TOTAL</th>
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
            @endphp
            <tr>
                <td class="fs-s-1 text-center">{{ $assessment->fiscal_year }}</td>
                <td class="fs-s-1 text-center">PREDIAL</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($assessment->record?->appraisal_value ?? MoneyFactory::zero()), 0, thousands_separator: '.') }}</td>
                <td class="fs-s-1 text-center">{{ \App\Private\Support\Treasury\PropertyTax\PropertyRateDisplay::forDetail($propertyDetail, $assessment->record) }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($grossPredial), 0, thousands_separator: '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($propertyDetail?->interest ?? MoneyFactory::zero()), 0, thousands_separator: '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($sobretasa), 0, thousands_separator: '.') }}</td>
                <td class="fs-s-1" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($assessment->total), 0, thousands_separator: '.') }}</td>
            </tr>
        @endforeach

        <tr>
            <td class="fs-0 fw-bold text-right" colspan="7">TOTAL</td>
            <td class="fs-0 fw-bold" style="white-space: nowrap;">${{ number_format($grand_total, 0, thousands_separator: '.') }}</td>
        </tr>

        @if($invoice->prior_years_amount !== null && $priorYearsFromYear !== null)
            <tr>
                <td class="fs-s-1 fw-bold" colspan="7">
                    IMPUESTO PREDIAL UNIFICADO VIGENCIAS ANTERIORES (FACTURACIÓN {{ $priorYearsFromYear - 2 }}-{{ $priorYearsFromYear - 1 }})
                </td>
                <td class="fs-s-1 fw-bold" style="white-space: nowrap;">${{ number_format(MoneyFactory::toWholeUnitDecimalString($invoice->prior_years_amount), 0, thousands_separator: '.') }}</td>
            </tr>
        @endif
    </tbody>
</table>
