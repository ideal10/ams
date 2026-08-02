<?php

namespace App\Private\Services\Treasury;

use App\Private\Calculators\Treasury\PropertyTax\AssessmentCalculationResult;
use App\Private\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Private\Calculators\Treasury\PropertyTax\PropertyTaxCalculator;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PropertyTaxCalculationService
{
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
            $this->calculator->calculate($this->resolveContexts(
                property: $property,
                interest_enabled: $interest_enabled,
                incentive_discount_enabled: $incentive_discount_enabled,
                interest_discount_enabled: $interest_discount_enabled,
                to: $to,
                now: $now,
            )),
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
                $this->calculator->calculate($this->resolveContexts(
                    property: $property,
                    interest_enabled: $interest_enabled,
                    incentive_discount_enabled: $incentive_discount_enabled,
                    interest_discount_enabled: $interest_discount_enabled,
                    to: $to,
                    now: $now,
                )),
            );
        });
    }

    /**
     * @return array<int, CalculationContext>
     */
    protected function resolveContexts(
        Property $property,
        bool $interest_enabled,
        bool $incentive_discount_enabled,
        bool $interest_discount_enabled,
        ?CarbonInterface $to,
        ?CarbonInterface $now,
    ): array {
        return $property->records()
            ->whereNull('paid_at')
            ->orderBy('fiscal_year')
            ->latest()
            ->get()
            ->unique('fiscal_year')
            ->values()
            ->map(fn (PropertyRecord $record) => $this->context_resolver->resolve(
                record: $record,
                interest_enabled: $interest_enabled,
                incentive_discount_enabled: $incentive_discount_enabled,
                interest_discount_enabled: $interest_discount_enabled,
                to: $to,
                now: $now,
            ))
            ->all();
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
                'gross_value' => $detail->gross_value,
                'value' => $detail->value,
                'incentive_discount' => $detail->incentive_discount,
                'net_value' => $detail->net_value,
                'interest' => $detail->interest,
                'interest_discount' => $detail->interest_discount,
                'total' => $detail->total,
                'rate_id' => $detail->rate_id,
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
}
