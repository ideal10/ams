<?php

namespace App\Private\Services\Treasury;

use App\Private\Calculators\Treasury\PropertyTax\AssessmentCalculationResult;
use App\Private\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Private\Calculators\Treasury\PropertyTax\DetailCalculationResult;
use App\Private\Calculators\Treasury\PropertyTax\PropertyTaxCalculator;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Money\Money;

/**
 * Developer-facing view of everything the property tax calculator resolves and produces for a property.
 *
 * Unlike `PropertyTaxCalculationService` it never persists and never hides a year: every fiscal year the
 * property has a record for is resolved and calculated (paid or not), the whole consecutive chain feeds the
 * rate caps exactly as in a real run, and a year that cannot be calculated is reported instead of aborting.
 */
class PropertyTaxCalculationInspector
{
    public function __construct(
        protected PropertyTaxCalculator $calculator,
        protected PropertyTaxCalculationContextResolver $context_resolver,
    ) {}

    /**
     * @param  array<int, int>|null  $years  Only report these fiscal years (every year is still calculated).
     * @return array{
     *     now: string,
     *     to: string,
     *     options: array<string, bool>,
     *     years: array<int, array<string, mixed>>
     * }
     */
    public function inspect(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
        ?array $years = null,
    ): array {
        $now ??= now();
        $to ??= $now;

        $records = $property->records()->newestVersionFirst()->get();
        $versions = $records->groupBy('fiscal_year');
        $persisted = $property->assessments()->orderByDesc('created_at')->get()->unique('fiscal_year')->keyBy('fiscal_year');

        $contexts = [];
        $errors = [];

        foreach ($records->unique('fiscal_year')->sortBy('fiscal_year') as $record) {
            try {
                // A detached copy: the resolver caches a first-seen rate onto an existing record, which a
                // read-only inspection must never write.
                $contexts[(int) $record->fiscal_year] = $this->context_resolver->resolve(
                    record: $this->detach($record),
                    interest_enabled: $interest_enabled,
                    incentive_discount_enabled: $incentive_discount_enabled,
                    interest_discount_enabled: $interest_discount_enabled,
                    to: $to,
                    now: $now,
                );
            } catch (PropertyTaxCalculationException $e) {
                $errors[(int) $record->fiscal_year] = $e->getMessage();
            }
        }

        $results = [];

        foreach ($this->calculator->calculate(array_values($contexts)) as $result) {
            $results[(int) $result->context->record->fiscal_year] = $result;
        }

        $report = [];

        foreach ($records->unique('fiscal_year')->sortBy('fiscal_year') as $record) {
            $year = (int) $record->fiscal_year;

            if ($years !== null && ! in_array($year, $years, true)) {
                continue;
            }

            $result = $results[$year] ?? null;

            $report[] = [
                'fiscal_year' => $year,
                'status' => $result !== null ? 'calculated' : 'error',
                'error' => $errors[$year] ?? null,
                'record' => $record->attributesToArray(),
                'is_paid' => $record->paid_at !== null,
                'is_settled' => $record->settled_at !== null,
                'versions' => $versions[$year]->map(fn (PropertyRecord $version): array => [
                    'id' => $version->id,
                    'created_at' => $version->created_at?->toIso8601String(),
                    'paid_at' => $version->paid_at?->toIso8601String(),
                    'settled_at' => $version->settled_at?->toIso8601String(),
                    'is_used' => $version->is($record),
                ])->values()->all(),
                'context' => $result !== null ? $this->contextToArray($result->context, $results[$year - 1] ?? null) : null,
                'totals' => $result !== null ? $this->totalsToArray($result) : null,
                'details' => $result !== null ? array_map($this->detailToArray(...), $result->details) : [],
                'persisted_assessment' => isset($persisted[$year]) ? [
                    'id' => $persisted[$year]->id,
                    'total' => $this->money($persisted[$year]->total),
                    'created_at' => $persisted[$year]->created_at?->toIso8601String(),
                ] : null,
            ];
        }

        return [
            'now' => $now->toIso8601String(),
            'to' => $to->toIso8601String(),
            'options' => [
                'interest_enabled' => $interest_enabled,
                'incentive_discount_enabled' => $incentive_discount_enabled,
                'interest_discount_enabled' => $interest_discount_enabled,
            ],
            'years' => $report,
        ];
    }

    protected function detach(PropertyRecord $record): PropertyRecord
    {
        $detached = $record->replicate();
        $detached->id = $record->id;

        return $detached;
    }

    /**
     * @return array<string, mixed>
     */
    protected function contextToArray(CalculationContext $context, ?AssessmentCalculationResult $previous): array
    {
        $calculator = $context->interestCalculator;

        return [
            'statute' => $context->statute->attributesToArray(),
            'flags' => [
                'interest_enabled' => $context->interestEnabled,
                'incentive_discount_enabled' => $context->incentiveDiscountEnabled,
                'interest_discount_enabled' => $context->interestDiscountEnabled,
            ],
            'incentive_discount' => $context->incentiveDiscount?->attributesToArray(),
            'interest_discount' => $context->interestDiscount?->attributesToArray(),
            'interest' => $calculator === null ? null : [
                'days_of_delay' => $calculator->getDaysOfDelay(),
                'daily_rate' => $calculator->getDailyRate(),
            ],
            'concepts' => array_map(fn (Concept $concept): array => [
                'id' => $concept->id,
                'type' => $concept->type,
                'min_value' => $this->money($concept->min_value),
                'rate' => $concept->resolvedRate?->attributesToArray(),
            ], $context->concepts),
            'previous_year' => $previous === null ? null : [
                'fiscal_year' => (int) $previous->context->record->fiscal_year,
                'total_value' => $this->money($previous->totalValue),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function totalsToArray(AssessmentCalculationResult $result): array
    {
        return [
            'value' => $this->money($result->totalValue),
            'incentive_discount' => $this->money($result->totalIncentiveDiscount),
            'interest' => $this->money($result->totalInterest),
            'interest_discount' => $this->money($result->totalInterestDiscount),
            'total' => $this->money($result->total),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function detailToArray(DetailCalculationResult $detail): array
    {
        return [
            'type' => $detail->type,
            'concept_rate' => $detail->conceptRate->attributesToArray(),
            'gross_value' => $this->money($detail->grossValue),
            'value' => $this->money($detail->value),
            'incentive_discount' => $this->money($detail->incentiveDiscount),
            'net_value' => $this->money($detail->netValue),
            'interest' => $this->money($detail->interest),
            'interest_discount' => $this->money($detail->interestDiscount),
            'total' => $this->money($detail->total),
            'applied_caps' => array_map(fn ($cap): array => [
                'type' => $cap->type->value,
                'label' => $cap->type->label(),
                'values' => $cap->values,
            ], $detail->appliedCaps),
        ];
    }

    protected function money(?Money $money): ?string
    {
        return $money === null ? null : MoneyFactory::toDecimalString($money);
    }
}
