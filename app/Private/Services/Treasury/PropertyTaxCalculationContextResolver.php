<?php

namespace App\Private\Services\Treasury;

use App\Private\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Private\Calculators\Treasury\PropertyTax\LateInterestCalculator;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// TODO: Reimplement `getDueDate()`

class PropertyTaxCalculationContextResolver
{
    /**
     * Per-instance memoization of resolveStatute()/resolveRateSettings()'s underlying
     * queries, keyed by fiscal year (+ month for the current-year statute lookup).
     * Safe because this resolver is constructed once and reused across every property
     * record in a calculation batch (e.g. mass persuasive invoice/account statement
     * generation), where the same fiscal years repeat across many properties.
     *
     * @var array<string, Statute>
     */
    protected array $statuteCache = [];

    /**
     * @var array<int, Collection<int, RateSetting>>
     */
    protected array $rateSettingCandidatesCache = [];

    public function resolve(
        PropertyRecord $record,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): CalculationContext {
        $now ??= now();
        $incentive_discount_enabled = $incentive_discount_enabled && $this->isCurrentFiscalYear($record, $now);
        $statute = $this->resolveStatute($record, $now);
        $incentive_discount_enabled = $incentive_discount_enabled &&
            ! $this->hasPriorDebtBlockingIncentiveDiscount($record, $statute);

        if ($statute->interest_start_year !== null) {
            $interest_enabled = $record->fiscal_year >= $statute->interest_start_year;

            if (
                $interest_enabled &&
                $statute->interest_start_month !== null &&
                $this->isCurrentFiscalYear($record, $now)
            ) {
                $interest_enabled = $now->month >= $statute->interest_start_month;
            }
        }

        // Guard: interest and incentive discounts are mutually exclusive.
        // When interest applies the incentive window has closed, so block discounts
        // before they are resolved to avoid reducing the base amount interest runs on.
        if ($interest_enabled) {
            $incentive_discount_enabled = false;
        }

        $rate_settings = $this->resolveRateSettings($record);

        $property_rate = collect($rate_settings)->first(fn (RateSetting $r) => $r->type === 'property');

        if ($property_rate === null && $record->rate_per_mille !== null) {
            // No rate setting covers this fiscal year; synthesise one from the stored per-mille value.
            // Filters and caps are pre-loaded as empty so the relation is never queried on an unsaved model.
            $fallback = new RateSetting([
                'type' => 'property',
                'value' => $record->rate_per_mille,
                'divisor' => 1000,
                'min_value' => null,
                'has_incentive_discount' => true,
                'has_interest' => true,
                'has_interest_discount' => true,
            ]);
            $fallback->setRelation('filters', collect());
            $fallback->setRelation('caps', collect());
            $rate_settings[] = $fallback;
        } elseif ($property_rate !== null && $record->rate_per_mille === null && $record->exists) {
            // Cache the effective rate on the record so it can serve as fallback in future calculations.
            $record->rate_per_mille = $property_rate->value / $property_rate->divisor * 1000;
            $record->saveQuietly();
        }

        $incentive_discount = null;
        $interest_calculator = null;
        $interest_discount = null;

        if ($incentive_discount_enabled) {
            $incentive_discount = $this->resolveIncentiveDiscount($record, $now);
        }

        if ($interest_enabled) {
            $interest_calculator = $this->resolveInterestCalculator($record, $statute, $to, $now);
        }

        if ($interest_discount_enabled) {
            $interest_discount = $this->resolveInterestDiscount($record);
        }

        return new CalculationContext(
            record: $record,
            statute: $statute,
            rateSettings: $rate_settings,
            interestEnabled: $interest_enabled,
            incentiveDiscountEnabled: $incentive_discount_enabled,
            interestDiscountEnabled: $interest_discount_enabled,
            incentiveDiscount: $incentive_discount,
            interestDiscount: $interest_discount,
            interestCalculator: $interest_calculator,
            now: $now,
            to: $to,
        );
    }

    public function resolveStatute(PropertyRecord $record, CarbonInterface $now): Statute
    {
        $isCurrentFiscalYear = $this->isCurrentFiscalYear($record, $now);
        $cacheKey = $record->fiscal_year.':'.($isCurrentFiscalYear ? $now->month : '*');

        if (array_key_exists($cacheKey, $this->statuteCache)) {
            return $this->statuteCache[$cacheKey];
        }

        $statute = Statute::query()
            ->inYearRange($record->fiscal_year)
            ->when($isCurrentFiscalYear, fn ($q) => $q->inMonthRange($now->month))
            ->orderByDesc('created_at')
            ->first();

        if ($statute === null) {
            throw new PropertyTaxCalculationException(
                'No applicable statute found for the specified fiscal year.',
                'exceptions.org.treasury.no_applicable_statute'
            );
        }

        return $this->statuteCache[$cacheKey] = $statute;
    }

    /**
     * @return array<int, RateSetting>
     */
    public function resolveRateSettings(PropertyRecord $record): array
    {
        // Only the candidate query (which rate settings exist for this fiscal year) is
        // cached — which of those candidates actually applies still depends on the
        // record's own attributes (stratum, property type, etc. via rateSettingApplies())
        // and must be re-evaluated per record.
        $rate_settings = $this->rateSettingCandidatesCache[$record->fiscal_year] ??= RateSetting::query()
            ->inYearRange($record->fiscal_year)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $applicable_rate_settings = [];

        foreach ($rate_settings as $rate_setting) {
            if ($this->rateSettingApplies($rate_setting, $record)) {
                $duplicate = collect($applicable_rate_settings)->first(fn ($r) => $r->type === $rate_setting->type);

                if ($duplicate !== null) {
                    throw new PropertyTaxCalculationException(
                        "Multiple applicable rate settings of type '{$rate_setting->type}' found for fiscal year {$record->fiscal_year}.",
                        'exceptions.org.treasury.multiple_applicable_rate_settings'
                    );
                }

                $applicable_rate_settings[] = $rate_setting;
            }
        }

        return $applicable_rate_settings;
    }

    public function resolveIncentiveDiscount(PropertyRecord $record, CarbonInterface $now): ?IncentiveDiscount
    {
        return IncentiveDiscount::query()
            ->inYearRange($record->fiscal_year)
            ->inMonthRange($now->month)
            ->first();
    }

    public function resolveInterestCalculator(
        PropertyRecord $record,
        Statute $statute,
        ?CarbonInterface $to,
        CarbonInterface $now,
    ): LateInterestCalculator {
        return LateInterestCalculator::fromDates(
            $this->getInterestStartDate($record, $statute),
            $to,
            $now,
        );
    }

    public function resolveInterestDiscount(PropertyRecord $record): ?InterestDiscount
    {
        return InterestDiscount::query()
            ->inYearRange($record->fiscal_year)
            ->first();
    }

    protected function isCurrentFiscalYear(PropertyRecord $record, CarbonInterface $now): bool
    {
        return $now->year == $record->fiscal_year;
    }

    protected function hasPriorDebtBlockingIncentiveDiscount(PropertyRecord $record, Statute $statute): bool
    {
        if ($statute->has_incentive_discount_on_debt) {
            return false;
        }

        return $record->property()
            ->whereHas('records', fn ($query) => $query
                ->where('fiscal_year', '<', $record->fiscal_year)
                ->whereNull('paid_at')
            )
            ->exists();
    }

    protected function getInterestStartDate(PropertyRecord $record, Statute $statute): CarbonInterface
    {
        $date = (new Carbon)->setYear((int) $record->fiscal_year)->startOfYear();

        if ($statute->interest_start_month) {
            $date->setMonth((int) $statute->interest_start_month)->endOfMonth();
        }

        return $date;
    }

    protected function rateSettingApplies(RateSetting $rate_setting, PropertyRecord $record): bool
    {
        foreach ($rate_setting->filters as $rate_filter) {
            $callable = $rate_filter->type->callable();
            if (! $callable($rate_filter->values, $record)) {
                return false;
            }
        }

        return true;
    }
}
