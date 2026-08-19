<?php

namespace App\Private\Services\Treasury;

use App\Private\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Private\Calculators\Treasury\PropertyTax\LateInterestCalculator;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// TODO: Reimplement `getDueDate()`

class PropertyTaxCalculationContextResolver
{
    /**
     * Per-instance memoization of resolveStatute()/resolveConcepts()'s underlying
     * queries, keyed by fiscal year (+ month for the current-year statute lookup).
     * Safe because this resolver is constructed once and reused across every property
     * record in a calculation batch (e.g. mass persuasive invoice/account statement
     * generation), where the same fiscal years repeat across many properties.
     *
     * @var array<string, Statute>
     */
    protected array $statuteCache = [];

    /**
     * @var array<int, Collection<int, ConceptRate>>
     */
    protected array $conceptRateCandidatesCache = [];

    /**
     * @var array<int, Concept>
     */
    protected array $propertyConceptCache = [];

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
        $property_concept = $this->resolvePropertyConcept($record, $statute);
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

        $concepts = $this->resolveConcepts($record);

        $resolved_property_concept = collect($concepts)->first(fn (Concept $c) => $c->type === 'property');

        // HOTFIX (2026-08-18, temporary): prefer the record's cached rate_per_mille
        // (populated from legacy tasa_por_mil by MigrateDFU, or cached below from a prior
        // calculation) over the configured ConceptRate, falling back to the configured
        // concept rates only when rate_per_mille is missing. This inverts the normal
        // priority while property concept rate configuration is being corrected — it is
        // NOT the intended permanent behavior. Once concept rates are trustworthy again,
        // remove this branch so the configured rate is preferred first, as designed, and
        // restore the "last resort" fallback described on resolveApplicablePropertyRate().
        if ($record->rate_per_mille !== null) {
            $fallback_rate = new ConceptRate([
                'value' => $record->rate_per_mille,
                'divisor' => 1000,
            ]);
            $fallback_rate->setRelation('filters', collect());
            $fallback_rate->setRelation('concept', $property_concept);

            // Drop any property concept resolved normally above so it isn't duplicated
            // alongside the rate_per_mille-derived one.
            $concepts = array_values(array_filter($concepts, fn (Concept $c) => $c->type !== 'property'));
            $concepts[] = $property_concept->withResolvedRate($fallback_rate);
        } elseif ($resolved_property_concept === null) {
            // No configured rate covers this fiscal year either via the general pass
            // above or the concept's own rates — nothing left to calculate from.
            $fallback_rate = $this->resolveApplicablePropertyRate($property_concept, $record);

            if ($fallback_rate === null) {
                throw new PropertyTaxCalculationException(
                    'exceptions.private.treasury.missing_property_concept',
                    ['fiscal_year' => $record->fiscal_year]
                );
            }

            $concepts[] = $property_concept->withResolvedRate($fallback_rate);
        } elseif ($record->exists) {
            // Cache the effective rate on the record so it can serve as fallback in future calculations.
            $resolved = $resolved_property_concept->requireResolvedRate();
            $record->rate_per_mille = $resolved->value / $resolved->divisor * 1000;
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
            concepts: $concepts,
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
                'exceptions.private.treasury.no_applicable_statute'
            );
        }

        return $this->statuteCache[$cacheKey] = $statute;
    }

    /**
     * Every statute must define a 'property' concept — its rates may not cover every
     * fiscal year (see resolveApplicablePropertyRate(), and the HOTFIX comment in
     * resolve() for the record's cached rate_per_mille), but the concept itself (and its
     * min_value, caps, and discount/interest flags) must always exist.
     */
    public function resolvePropertyConcept(PropertyRecord $record, Statute $statute): Concept
    {
        if (array_key_exists($statute->id, $this->propertyConceptCache)) {
            return $this->propertyConceptCache[$statute->id];
        }

        $concept = Concept::query()
            ->where('statute_id', $statute->id)
            ->where('type', 'property')
            ->first();

        if ($concept === null) {
            throw new PropertyTaxCalculationException(
                'exceptions.private.treasury.missing_property_concept',
                ['fiscal_year' => $record->fiscal_year]
            );
        }

        return $this->propertyConceptCache[$statute->id] = $concept;
    }

    /**
     * @return array<int, Concept>
     */
    public function resolveConcepts(PropertyRecord $record): array
    {
        // Only the candidate query (which concept rates exist for this fiscal year) is
        // cached — which of those candidates actually applies still depends on the
        // record's own attributes (stratum, property type, etc. via conceptApplies())
        // and must be re-evaluated per record.
        $concept_rates = $this->conceptRateCandidatesCache[$record->fiscal_year] ??= ConceptRate::query()
            ->inYearRange($record->fiscal_year)
            ->with(['concept', 'filters'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $applicable_concepts = [];

        foreach ($concept_rates as $concept_rate) {
            $concept = $concept_rate->concept;

            if ($this->conceptApplies($concept_rate, $record)) {
                $duplicate = collect($applicable_concepts)->first(fn ($c) => $c->type === $concept->type);

                if ($duplicate !== null) {
                    throw new PropertyTaxCalculationException(
                        'exceptions.private.treasury.multiple_applicable_concepts',
                        ['type' => $concept->type, 'fiscal_year' => $record->fiscal_year]
                    );
                }

                $applicable_concepts[] = $concept->withResolvedRate($concept_rate);
            }
        }

        return $applicable_concepts;
    }

    /**
     * Scoped fallback for when resolveConcepts()'s general pass found no applicable rate
     * for the property concept this fiscal year — re-checks just this concept's own rates
     * (open-ended ones included) using the same conceptApplies() filtering logic.
     *
     * Only reached when the record has no cached rate_per_mille — see the HOTFIX comment
     * in resolve(), which currently checks rate_per_mille before this method.
     */
    public function resolveApplicablePropertyRate(Concept $property_concept, PropertyRecord $record): ?ConceptRate
    {
        $applicable_rates = $property_concept->rates()
            ->inYearRange((int) $record->fiscal_year)
            ->with('filters')
            ->get()
            ->filter(fn (ConceptRate $rate) => $this->conceptApplies($rate, $record));

        if ($applicable_rates->count() > 1) {
            throw new PropertyTaxCalculationException(
                'exceptions.private.treasury.multiple_applicable_concepts',
                ['type' => $property_concept->type, 'fiscal_year' => $record->fiscal_year]
            );
        }

        return $applicable_rates->first();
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
            $date->setMonth((int) $statute->interest_start_month)->startOfMonth();
        }

        return $date;
    }

    protected function conceptApplies(ConceptRate $concept_rate, PropertyRecord $record): bool
    {
        foreach ($concept_rate->filters as $rate_filter) {
            $callable = $rate_filter->type->callable();
            if (! $callable($rate_filter->values, $record)) {
                return false;
            }
        }

        return true;
    }
}
