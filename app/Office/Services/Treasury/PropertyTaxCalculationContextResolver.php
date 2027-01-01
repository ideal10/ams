<?php

namespace App\Office\Services\Treasury;

use App\Office\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Office\Calculators\Treasury\PropertyTax\LateInterestCalculator;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\ConceptRate;
use App\Office\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Office\Models\Treasury\PropertyTax\InterestDiscount;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Support\LocalDate;
use Carbon\CarbonInterface;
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

    /**
     * Per-instance memoization of resolveApplicablePropertyRate()'s underlying query,
     * keyed by "{concept_id}:{fiscal_year}" — same batching rationale as
     * $conceptRateCandidatesCache above.
     *
     * @var array<string, Collection<int, ConceptRate>>
     */
    protected array $propertyRateCandidatesCache = [];

    public function resolve(
        PropertyRecord $record,
        bool $interest_enabled = true,
        bool $incentive_discount_enabled = true,
        bool $interest_discount_enabled = true,
        ?CarbonInterface $to = null,
        ?CarbonInterface $now = null,
    ): CalculationContext {
        $now ??= now();
        $to ??= $now;
        // Which fiscal year and month it is, is decided where the entity is.
        $today = LocalDate::at($now);
        $incentive_discount_enabled = $incentive_discount_enabled && $this->isCurrentFiscalYear($record, $today);
        $statute = $this->resolveStatute($record, $today);
        $property_concept = $this->resolvePropertyConcept($record, $statute);
        $incentive_discount_enabled = $incentive_discount_enabled &&
            ! $this->hasPriorDebtBlockingIncentiveDiscount($record, $statute);

        if ($statute->interest_start_year !== null) {
            $interest_enabled = $record->fiscal_year >= $statute->interest_start_year;

            if (
                $interest_enabled &&
                $statute->interest_start_month !== null &&
                $this->isCurrentFiscalYear($record, $today)
            ) {
                $interest_enabled = $today->month >= $statute->interest_start_month;
            }
        }

        // A statute without an explicit interest start (what v0.1's `inicio_anio=1` becomes) charged late
        // interest on the open year only once no incentive window was open: while one is, the year gets
        // the discount and no interest. A statute that sets its interest start keeps that start.
        if (
            $statute->interest_start_year === null &&
            $interest_enabled &&
            $incentive_discount_enabled &&
            $this->resolveIncentiveDiscount($record, $today) !== null
        ) {
            $interest_enabled = false;
        }

        // Guard: interest and incentive discounts are mutually exclusive.
        // When interest applies the incentive window has closed, so block discounts
        // before they are resolved to avoid reducing the base amount interest runs on.
        if ($interest_enabled) {
            $incentive_discount_enabled = false;
        }

        $concepts = $this->resolveConcepts($record);

        // The property concept's rate is always resolved independently below (see
        // resolvePropertyRate()) rather than through the general multi-type pass above —
        // drop any property-type match resolveConcepts() found so it can't disagree with
        // or duplicate the one we resolve next.
        $concepts = array_values(array_filter($concepts, fn (Concept $c) => $c->type !== 'property'));

        $property_rate = $this->resolvePropertyRate($property_concept, $record, $today);

        $concepts[] = $property_concept->withResolvedRate($property_rate);

        $incentive_discount = null;
        $interest_calculator = null;
        $interest_discount = null;

        if ($incentive_discount_enabled) {
            $incentive_discount = $this->resolveIncentiveDiscount($record, $today);
        }

        if ($interest_enabled) {
            $interest_calculator = $this->resolveInterestCalculator($record, $statute, $to);
        }

        if ($interest_discount_enabled) {
            $interest_discount = $this->resolveInterestDiscount($today);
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
            ->active()
            ->inYearRange($record->fiscal_year)
            ->when($isCurrentFiscalYear, fn ($q) => $q->inMonthRange($now->month))
            ->orderByDesc('created_at')
            ->first();

        if ($statute === null) {
            throw new PropertyTaxCalculationException(
                'exceptions.office.treasury.no_applicable_statute',
                ['fiscal_year' => $record->fiscal_year]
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
                'exceptions.office.treasury.missing_property_concept',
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

            // The property concept's rate is resolved on its own (resolvePropertyRate()); letting its overlapping
            // rate cards compete here would make a property uncalculable even for a closed, recorded year.
            if ($concept->type === 'property') {
                continue;
            }

            if ($this->conceptApplies($concept_rate, $record)) {
                $duplicate = collect($applicable_concepts)->first(fn ($c) => $c->type === $concept->type);

                if ($duplicate !== null) {
                    throw new PropertyTaxCalculationException(
                        'exceptions.office.treasury.multiple_applicable_concepts',
                        ['type' => $concept->type, 'fiscal_year' => $record->fiscal_year]
                    );
                }

                $applicable_concepts[] = $concept->withResolvedRate($concept_rate);
            }
        }

        return $applicable_concepts;
    }

    /**
     * Resolves the property concept's own configured rate for this fiscal year — checks
     * just this concept's rates (open-ended ones included) using the same
     * conceptApplies() filtering logic used generically in resolveConcepts().
     *
     * Only reached when the record has no cached rate_per_mille — see the HOTFIX comment
     * in resolve(), which currently checks rate_per_mille before this method.
     */
    public function resolveApplicablePropertyRate(Concept $property_concept, PropertyRecord $record): ?ConceptRate
    {
        $cacheKey = $property_concept->id.':'.$record->fiscal_year;

        $candidate_rates = $this->propertyRateCandidatesCache[$cacheKey] ??= $property_concept->rates()
            ->inYearRange((int) $record->fiscal_year)
            ->with('filters')
            ->get();

        $applicable_rates = $candidate_rates->filter(fn (ConceptRate $rate) => $this->conceptApplies($rate, $record));

        if ($applicable_rates->count() > 1) {
            throw new PropertyTaxCalculationException(
                'exceptions.office.treasury.multiple_applicable_concepts',
                ['type' => $property_concept->type, 'fiscal_year' => $record->fiscal_year]
            );
        }

        return $applicable_rates->first();
    }

    /**
     * The rate a fiscal year's property tax is charged at.
     *
     * A closed year keeps the rate recorded on its property record: it is what the year was liquidated
     * with (imported from the legacy per-appraisal rate, or cached from the year's first calculation),
     * and the legacy rate cards were edited after the fact and cover only some years. The open year uses
     * the configured rate cards, and falls back to the recorded rate while it has no card yet.
     */
    protected function resolvePropertyRate(Concept $property_concept, PropertyRecord $record, CarbonInterface $now): ConceptRate
    {
        $recorded_rate = null;

        if ($record->rate_per_mille !== null) {
            $recorded_rate = new ConceptRate([
                'value' => $record->rate_per_mille,
                'divisor' => 1000,
            ]);
            $recorded_rate->setRelation('filters', collect());
            $recorded_rate->setRelation('concept', $property_concept);
        }

        if ($recorded_rate !== null && $record->fiscal_year < $now->year) {
            return $recorded_rate;
        }

        $configured_rate = $this->resolveApplicablePropertyRate($property_concept, $record);

        if ($configured_rate !== null) {
            if ($record->exists && $record->rate_per_mille === null) {
                // Remember the rate the year was first calculated with: it becomes the closed year's rate.
                $record->rate_per_mille = $configured_rate->value / $configured_rate->divisor * 1000;
                $record->saveQuietly();
            }

            return $configured_rate;
        }

        return $recorded_rate ?? throw new PropertyTaxCalculationException(
            'exceptions.office.treasury.missing_property_concept',
            ['fiscal_year' => $record->fiscal_year]
        );
    }

    public function resolveIncentiveDiscount(PropertyRecord $record, CarbonInterface $now): ?IncentiveDiscount
    {
        return IncentiveDiscount::query()
            ->active()
            ->inYearRange($record->fiscal_year)
            ->inMonthRange($now->month)
            ->orderBy('applies_to_month')
            ->first();
    }

    public function resolveInterestCalculator(
        PropertyRecord $record,
        Statute $statute,
        ?CarbonInterface $to,
    ): LateInterestCalculator {
        return LateInterestCalculator::fromDates(
            $this->getInterestStartDate($record, $statute),
            $to,
        );
    }

    /**
     * The national interest discount in force on the calculation date: the latest one whose
     * start year has been reached, applied to every fiscal year being paid (so a past debt
     * settled today gets today's discount), matching how v0.1 chose it.
     */
    public function resolveInterestDiscount(CarbonInterface $now): ?InterestDiscount
    {
        return InterestDiscount::query()
            ->active()
            ->inYearRange($now->year)
            ->orderByDesc('applies_from_year')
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
                ->outstanding()
            )
            ->exists();
    }

    /**
     * The instant late interest starts to run: the first day of its month where
     * the entity is, so the days of delay change at its midnight.
     */
    protected function getInterestStartDate(PropertyRecord $record, Statute $statute): CarbonInterface
    {
        return LocalDate::startOfDay(sprintf('%04d-%02d-01', $record->fiscal_year, $statute->interest_start_month ?: 1));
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
