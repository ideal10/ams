<?php

namespace App\Private\Services\Treasury;

use App\Private\Calculators\Treasury\PropertyTax\AssessmentCalculationResult;
use App\Private\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Private\Calculators\Treasury\PropertyTax\PropertyTaxCalculator;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Money\Money;

class PropertyTaxCalculationService
{
    /**
     * How many years back a rate cap's baseline is rebuilt from a year's records (v0.1's recursion limit).
     */
    public const MAX_BASELINE_YEARS = 30;

    public function __construct(
        protected PropertyTaxCalculator $calculator,
        protected PropertyTaxCalculationContextResolver $context_resolver,
    ) {}

    /**
     * @return array<Assessment>
     */
    public function calculate(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): array {
        return array_map(
            fn (AssessmentCalculationResult $result): Assessment => $result->toModel(),
            $this->calculateResults(
                property: $property,
                interest_enabled: $interest_enabled,
                incentive_discount_enabled: $incentive_discount_enabled,
                interest_discount_enabled: $interest_discount_enabled,
                to: $to,
                now: $now,
            ),
        );
    }

    /**
     * @return array<int, Assessment>
     */
    public function calculateAndPersist(
        Property $property,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): array {
        return DB::transaction(function () use (
            $property,
            $interest_enabled,
            $incentive_discount_enabled,
            $interest_discount_enabled,
            $to,
            $now,
        ): array {
            return array_map(
                fn (AssessmentCalculationResult $result): Assessment => $this->persistAssessment($result),
                $this->calculateResults(
                    property: $property,
                    interest_enabled: $interest_enabled,
                    incentive_discount_enabled: $incentive_discount_enabled,
                    interest_discount_enabled: $interest_discount_enabled,
                    to: $to,
                    now: $now,
                ),
            );
        });
    }

    /**
     * Calculate the property's unpaid years together with the earlier years their rate caps are
     * measured against, and return only the unpaid ones.
     *
     * @return array<int, AssessmentCalculationResult>
     */
    protected function calculateResults(
        Property $property,
        bool $interest_enabled,
        bool $incentive_discount_enabled,
        bool $interest_discount_enabled,
        ?CarbonInterface $to,
        ?CarbonInterface $now,
    ): array {
        $records = $property->records()->newestVersionFirst()->get();
        $unpaid_records = $records->filter->isOutstanding()->unique('fiscal_year')->keyBy('fiscal_year');

        $contexts = $unpaid_records
            ->map(fn (PropertyRecord $record) => $this->context_resolver->resolve(
                record: $record,
                interest_enabled: $interest_enabled,
                incentive_discount_enabled: $incentive_discount_enabled,
                interest_discount_enabled: $interest_discount_enabled,
                to: $to,
                now: $now,
            ))
            ->all();

        $contexts += $this->resolveBaselineContexts(
            history: $records->unique('fiscal_year')->keyBy('fiscal_year'),
            target_years: $unpaid_records->keys()->all(),
            to: $to,
            now: $now,
        );

        ksort($contexts);

        return array_values(array_filter(
            $this->calculator->calculate(array_values($contexts)),
            fn (AssessmentCalculationResult $result): bool => $unpaid_records->has((int) $result->context->record->fiscal_year),
        ));
    }

    /**
     * Contexts of the years preceding each unpaid year, so a rate cap always has the previous year's
     * assessment to compare against even when that year is paid or was never billed (v0.1's
     * `Liquidacion::liquidacion_anterior()`).
     *
     * From each unpaid year the chain walks back through consecutive years that have a record, newest
     * version of each, until a year has no record, the walk meets a year already in the chain, or
     * MAX_BASELINE_YEARS is reached. A year with no applicable statute or rate cuts the chain there.
     * Interest never enters a cap baseline, so these years are resolved without it.
     *
     * @param  Collection<int, PropertyRecord>  $history  Newest version of every record of the property, keyed by fiscal year.
     * @param  array<int, int>  $target_years  Fiscal years that are calculated for their own sake.
     * @return array<int, CalculationContext> Keyed by fiscal year.
     */
    protected function resolveBaselineContexts(
        Collection $history,
        array $target_years,
        ?CarbonInterface $to,
        ?CarbonInterface $now,
    ): array {
        $chain = array_fill_keys($target_years, true);
        $contexts = [];

        foreach ($target_years as $target_year) {
            for ($depth = 1, $year = $target_year - 1; $depth <= self::MAX_BASELINE_YEARS; $depth++, $year--) {
                if (isset($chain[$year]) || ! $history->has($year)) {
                    break;
                }

                try {
                    $contexts[$year] = $this->context_resolver->resolve(
                        record: $history->get($year),
                        interest_enabled: false,
                        incentive_discount_enabled: false,
                        interest_discount_enabled: false,
                        to: $to,
                        now: $now,
                    );
                } catch (PropertyTaxCalculationException) {
                    break;
                }

                $chain[$year] = true;
            }
        }

        return $contexts;
    }

    protected function persistAssessment(AssessmentCalculationResult $result): Assessment
    {
        $assessment = $result->toModel();
        $assessment->save();

        $now = now();
        $rows = [];

        foreach ($assessment->details as $detail) {
            $detail->id = (string) Str::ulid();
            $detail->assessment_id = $assessment->id;
            $detail->created_at = $now;
            $detail->updated_at = $now;
            $detail->exists = true;
            $detail->syncOriginal();

            $rows[] = [
                'id' => $detail->id,
                'type' => $detail->type,
                'gross_value' => $this->toNullableDecimalString($detail->gross_value),
                'value' => $this->toNullableDecimalString($detail->value),
                'incentive_discount' => $this->toNullableDecimalString($detail->incentive_discount),
                'net_value' => $this->toNullableDecimalString($detail->net_value),
                'interest' => $this->toNullableDecimalString($detail->interest),
                'interest_discount' => $this->toNullableDecimalString($detail->interest_discount),
                'total' => $this->toNullableDecimalString($detail->total),
                'applied_caps' => $detail->applied_caps === null ? null : json_encode($detail->applied_caps),
                'concept_rate_id' => $detail->concept_rate_id,
                'assessment_id' => $detail->assessment_id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            AssessmentDetail::insert($rows);
        }

        return $assessment;
    }

    /**
     * `AssessmentDetail::insert()` is a raw query-builder bulk insert, which
     * bypasses `MoneyCast` — so Money values must be converted to decimal
     * strings before reaching it.
     */
    protected function toNullableDecimalString(?Money $money): ?string
    {
        return $money === null ? null : MoneyFactory::toDecimalString($money);
    }
}
