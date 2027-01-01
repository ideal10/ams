<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\ConceptBase;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Enums\Treasury\IcaTax\SanctionBase;
use App\Office\Enums\Treasury\IcaTax\SanctionKind;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Models\Treasury\IcaTax\Concept;
use App\Office\Models\Treasury\IcaTax\ConceptRate;
use App\Office\Support\Money\MoneyFactory;
use Money\Money;

/**
 * Works out an ICA return, line by line, from what was typed and the
 * entity's rules. Pure: it reads nothing but its arguments, so the same
 * input and rules always give the same lines.
 *
 * Order (plan, "Calculation engine"): income (8 to 16) → activities (17) →
 * the concepts of lines 20 to 24, those based on line 20 last → total tax
 * (25) → credits and advances (26 to 30, 32) → sanctions (31) → balance (33
 * to 35) → discount (36) → interest (37) → totals (38 to 40).
 *
 * With the seeded legacy concepts (line 20: activity tax, 100 %, nearest
 * thousand, the municipal minimum even with no income; lines 21 and 23: a
 * percentage of line 20, nearest thousand) and `InterestMode::PERCENTAGE`,
 * it reproduces Financiero's `teso-industria.php` lines 8 to 40, except
 * that activity tax is rounded only when the year says so
 * (`actreondeoica`), and line 38 is never negative.
 */
class IcaDeclarationEngine
{
    /** Financiero's concept for ICA withheld (`tesoingresos_ica_det`), as the ReteICA screen books it. */
    public const string WITHHELD_FINANCIERO_CODE = 'P11';

    /** Financiero's concept for ICA interest, which the ReteICA screen books its interest to. */
    public const string INTEREST_FINANCIERO_CODE = 'P16';

    public function calculate(DeclarationInput $input, RuleSet $rules): DeclarationResult
    {
        if ($rules->formType->isWithholding()) {
            return $this->calculateWithholding($input, $rules);
        }

        $lines = [];
        $set = function (FormLine $line, Money $amount, array $explanation = [], ?int $conceptId = null) use (&$lines, $input): Money {
            $override = $input->overrides[$line->value] ?? null;
            $lines[$line->value] = new LineResult($line, $amount, $override['amount'] ?? $amount, $explanation, $override['reason'] ?? null, $conceptId);

            return $lines[$line->value]->amount;
        };

        foreach (FormLine::inputs() as $line) {
            // Line 38 is in thousands, so line 39 alone decides whether what is paid is in whole pesos.
            $amount = $line === FormLine::VOLUNTARY_PAYMENT ? LegacyRounding::toWholePeso($input->amount($line)) : $input->amount($line);
            $set($line, $amount, ['typed' => true]);
        }

        // Income (8 to 16).
        $inMunicipality = $set(FormLine::INCOME_IN_MUNICIPALITY, $input->amount(FormLine::GROSS_INCOME)->subtract($input->amount(FormLine::INCOME_OUTSIDE_MUNICIPALITY)), ['formula' => '8 - 9']);
        $deductions = array_reduce(
            [FormLine::RETURNS_AND_DISCOUNTS, FormLine::EXPORTS, FormLine::FIXED_ASSET_SALES, FormLine::EXCLUDED_INCOME, FormLine::EXEMPT_INCOME],
            fn (Money $carry, FormLine $line): Money => $carry->add($input->amount($line)),
            MoneyFactory::zero(),
        );
        $taxableIncome = $set(FormLine::TAXABLE_INCOME, $inMunicipality->subtract($deductions), ['formula' => '10 - (11 + 12 + 13 + 14 + 15)']);

        // Activities (17).
        $activities = [];
        $activitiesTax = MoneyFactory::zero();

        if ($input->calculationMode === CalculationMode::AUTOMATIC) {
            foreach ($input->activities as $activity) {
                $tax = LegacyRounding::ratio($activity->income, $activity->ratePerMil, 1000);
                $tax = $rules->roundActivityTax ? LegacyRounding::toNearestThousand($tax) : $tax;
                $activities[] = new ActivityResult($activity, $tax);
                $activitiesTax = $activitiesTax->add($tax);
            }
        }

        $set(FormLine::ACTIVITIES_TAX, $activitiesTax, [
            'formula' => $rules->roundActivityTax ? 'Σ R(ingreso × tarifa / 1000)' : 'Σ ingreso × tarifa / 1000',
            'activities' => count($activities),
        ]);

        // Concepts (20 to 24).
        $conceptAmounts = $this->concepts($input, $rules, $taxableIncome, $activitiesTax->add($input->amount(FormLine::ENERGY_LAW_56_TAX)));

        foreach (FormLine::conceptLines() as $line) {
            $ofLine = array_values(array_filter($conceptAmounts, fn (array $entry): bool => $entry['concept']->form_line === $line));
            $total = array_reduce($ofLine, fn (Money $carry, array $entry): Money => $carry->add($entry['amount']), MoneyFactory::zero());

            if ($input->calculationMode === CalculationMode::MANUAL) {
                $total = $input->manualAmounts[$line->value] ?? MoneyFactory::zero();
            }

            $set($line, $total, [
                'concepts' => array_map(fn (array $entry): array => $entry['explanation'], $ofLine),
                'manual' => $input->calculationMode === CalculationMode::MANUAL,
            ], count($ofLine) === 1 ? $ofLine[0]['concept']->id : null);
        }

        $componentConcepts = $this->conceptComponents($conceptAmounts, $lines);

        // Total tax (25).
        $totalTax = $set(FormLine::TOTAL_TAX, array_reduce(
            FormLine::conceptLines(),
            fn (Money $carry, FormLine $line): Money => $carry->add($lines[$line->value]->amount),
            MoneyFactory::zero(),
        ), ['formula' => '20 + 21 + 22 + 23 + 24']);

        // Sanctions (31).
        $sanctions = $this->sanctions($input, $rules, $totalTax, $lines);
        $sanctionTotal = array_reduce($sanctions, fn (Money $carry, SanctionResult $sanction): Money => $carry->add($sanction->amount), MoneyFactory::zero());
        $sanctionTotal = $set(FormLine::SANCTIONS, $sanctionTotal, ['sanctions' => count($sanctions)]);

        // Balance (33 to 35).
        $balance = $totalTax
            ->subtract($lines[FormLine::EXEMPTION->value]->amount)
            ->subtract($lines[FormLine::WITHHOLDINGS->value]->amount)
            ->subtract($lines[FormLine::SELF_WITHHOLDINGS->value]->amount)
            ->subtract($lines[FormLine::PRIOR_ADVANCE->value]->amount)
            ->add($lines[FormLine::NEXT_ADVANCE->value]->amount)
            ->add($sanctionTotal)
            ->subtract($lines[FormLine::PRIOR_FAVOR_BALANCE->value]->amount);
        $formula = ['formula' => '25 - 26 - 27 - 28 - 29 + 30 + 31 - 32'];
        $balanceDue = $set(FormLine::BALANCE_DUE, $balance->isNegative() ? MoneyFactory::zero() : $balance, $formula);
        $set(FormLine::FAVOR_BALANCE, $balance->isNegative() ? $balance->absolute() : MoneyFactory::zero(), $formula);
        $amountToPay = $set(FormLine::AMOUNT_TO_PAY, $balanceDue, ['formula' => '33']);

        // Discount (36) and interest (37), per concept that allows them.
        [$discount, $discountParts] = $this->discount($input, $rules, $componentConcepts, $amountToPay);
        $discount = $set(FormLine::DISCOUNT, $discount, ['parts' => $this->explainParts($discountParts)]);
        [$interest, $interestParts] = $this->interest($input, $rules, $componentConcepts, $amountToPay);
        $interest = $set(FormLine::INTEREST, $interest, ['parts' => $this->explainParts($interestParts)]);

        // Totals (38 to 40).
        $beforeRounding = $amountToPay->subtract($discount)->add($interest);
        $totalToPay = LegacyRounding::toNearestThousandHalfUp($beforeRounding);
        $totalToPay = $totalToPay->isNegative() ? MoneyFactory::zero() : $totalToPay;
        $set(FormLine::TOTAL_TO_PAY, $totalToPay, ['formula' => 'round(35 - 36 + 37, -3)']);
        $total = $set(FormLine::TOTAL_WITH_VOLUNTARY, $totalToPay->add($lines[FormLine::VOLUNTARY_PAYMENT->value]->amount), ['formula' => '38 + 39']);

        ksort($lines);

        return new DeclarationResult(
            lines: $lines,
            activities: $activities,
            sanctions: $sanctions,
            components: $this->postingComponents($lines, $componentConcepts, $sanctions, $discountParts, $interestParts, $discount, $interest),
            roundingAdjustment: $totalToPay->subtract($amountToPay->subtract($discount)->add($interest)),
            total: $total,
        );
    }

    /**
     * Each active concept's amount, the concepts based on line 20 after line
     * 20 itself.
     *
     * @return list<array{concept: Concept, amount: Money, explanation: array<string, mixed>}>
     */
    private function concepts(DeclarationInput $input, RuleSet $rules, Money $taxableIncome, Money $activityTax): array
    {
        $concepts = $rules->concepts;
        usort($concepts, fn (Concept $a, Concept $b): int => [$a->base === ConceptBase::ICA_TAX, $a->sort_order, $a->form_line->value]
            <=> [$b->base === ConceptBase::ICA_TAX, $b->sort_order, $b->form_line->value]);

        $results = [];
        $icaTax = MoneyFactory::zero();

        foreach ($concepts as $concept) {
            $rate = $this->rateFor($concept, $input, $rules, $taxableIncome);

            if ($rate === null) {
                $results[] = ['concept' => $concept, 'amount' => MoneyFactory::zero(), 'explanation' => ['concept' => $concept->code, 'rate' => null]];

                continue;
            }

            $base = match ($concept->base) {
                ConceptBase::TAXABLE_INCOME => $taxableIncome,
                ConceptBase::ACTIVITY_TAX => $activityTax,
                ConceptBase::ICA_TAX => $icaTax,
                ConceptBase::FINANCIAL_UNITS => MoneyFactory::fromDecimalString((string) $input->financialUnits),
                ConceptBase::FIXED => MoneyFactory::fromDecimalString('1'),
            };

            $amount = $concept->rounding->apply(LegacyRounding::ratio($base, (string) $rate->rate, $rate->divisor));
            $minimumApplied = false;

            if ($rate->minimum_amount !== null && ($base->isPositive() || $rate->minimum_without_base)) {
                $minimum = MoneyFactory::fromDecimalString((string) $rate->minimum_amount);

                if ($amount->lessThanOrEqual($minimum)) {
                    $amount = $minimum;
                    $minimumApplied = true;
                }
            }

            if ($rate->maximum_amount !== null) {
                $amount = Money::min($amount, MoneyFactory::fromDecimalString((string) $rate->maximum_amount));
            }

            if ($concept->form_line === FormLine::ICA_TAX) {
                $icaTax = $icaTax->add($amount);
            }

            $results[] = ['concept' => $concept, 'amount' => $amount, 'explanation' => [
                'concept' => $concept->code,
                'base' => $concept->base->value,
                'base_amount' => MoneyFactory::toDecimalString($base),
                'rate' => (string) $rate->rate,
                'divisor' => $rate->divisor,
                'rounding' => $concept->rounding->value,
                'minimum' => $rate->minimum_amount,
                'minimum_applied' => $minimumApplied,
                'maximum' => $rate->maximum_amount,
                'rate_id' => $rate->id,
                'statute' => $rate->statute_reference,
            ]];
        }

        return $results;
    }

    /**
     * The concept's rate in force for the year whose filters match, the
     * highest priority first.
     */
    private function rateFor(Concept $concept, DeclarationInput $input, RuleSet $rules, Money $taxableIncome): ?ConceptRate
    {
        return $concept->rates
            ->filter(fn (ConceptRate $rate): bool => $rate->appliesTo($rules->fiscalYear) && $this->matches($rate->filters ?? [], $input, $taxableIncome))
            ->sortByDesc(fn (ConceptRate $rate): array => [$rate->priority, $rate->valid_from_year])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function matches(array $filters, DeclarationInput $input, Money $taxableIncome): bool
    {
        $profile = $input->profile;
        $codes = array_map(fn (ActivityInput $activity): string => $activity->code, $input->activities);

        return (empty($filters['activity_codes']) || array_intersect($filters['activity_codes'], $codes) !== [])
            && (empty($filters['regimes']) || in_array($profile->regime, $filters['regimes'], true))
            && (empty($filters['person_types']) || in_array($profile->personType, $filters['person_types'], true))
            && (! isset($filters['min_establishments']) || $profile->establishments >= (int) $filters['min_establishments'])
            && (! isset($filters['max_establishments']) || $profile->establishments <= (int) $filters['max_establishments'])
            && (! isset($filters['has_signs']) || $profile->hasSigns === (bool) $filters['has_signs'])
            && (! isset($filters['income_from']) || $taxableIncome->greaterThanOrEqual(MoneyFactory::fromDecimalString((string) $filters['income_from'])))
            && (! isset($filters['income_to']) || $taxableIncome->lessThanOrEqual(MoneyFactory::fromDecimalString((string) $filters['income_to'])));
    }

    /**
     * What each concept charged as declared. When staff override a line with
     * one concept, the concept carries the override; a line with several
     * concepts shares it in proportion.
     *
     * @param  list<array{concept: Concept, amount: Money, explanation: array<string, mixed>}>  $conceptAmounts
     * @param  array<int, LineResult>  $lines
     * @return list<array{concept: Concept, amount: Money}>
     */
    private function conceptComponents(array $conceptAmounts, array $lines): array
    {
        $components = [];

        foreach (FormLine::conceptLines() as $line) {
            $ofLine = array_values(array_filter($conceptAmounts, fn (array $entry): bool => $entry['concept']->form_line === $line));
            $declared = $lines[$line->value]->amount;

            if ($ofLine === []) {
                continue;
            }

            $calculated = array_reduce($ofLine, fn (Money $carry, array $entry): Money => $carry->add($entry['amount']), MoneyFactory::zero());

            if ($calculated->equals($declared)) {
                foreach ($ofLine as $entry) {
                    $components[] = ['concept' => $entry['concept'], 'amount' => $entry['amount']];
                }

                continue;
            }

            $shares = $calculated->isZero() ? array_fill(0, count($ofLine), 1) : array_map(fn (array $entry): string => MoneyFactory::toDecimalString($entry['amount']), $ofLine);
            $allocated = $declared->allocate(array_map(fn (string|int $share): string => (string) $share, $shares));

            foreach ($ofLine as $index => $entry) {
                $components[] = ['concept' => $entry['concept'], 'amount' => $allocated[$index]];
            }
        }

        return $components;
    }

    /**
     * Late filing and correction sanctions from the rules, then those staff
     * added; staff may override any amount with a reason.
     *
     * @param  array<int, LineResult>  $lines
     * @return list<SanctionResult>
     */
    private function sanctions(DeclarationInput $input, RuleSet $rules, Money $totalTax, array $lines): array
    {
        $results = [];
        $monthsLate = $this->monthsLate($input);

        foreach ($rules->sanctionRules as $rule) {
            $applies = match ($rule->kind) {
                SanctionKind::LATE_FILING => $monthsLate > 0 && match ($rule->base) {
                    SanctionBase::TOTAL_TAX => $totalTax->isPositive(),
                    SanctionBase::GROSS_INCOME => ! $totalTax->isPositive(),
                    default => true,
                },
                SanctionKind::CORRECTION => $input->previousAmountToPay !== null,
                SanctionKind::OTHER => false,
            };

            if (! $applies) {
                continue;
            }

            $base = match ($rule->base) {
                SanctionBase::TOTAL_TAX => $totalTax,
                SanctionBase::GROSS_INCOME => $lines[FormLine::GROSS_INCOME->value]->amount,
                SanctionBase::CORRECTION_DIFFERENCE => $this->correctionDifference($input, $lines, $totalTax),
                SanctionBase::FIXED => MoneyFactory::fromDecimalString('1'),
            };

            if ($rule->base === SanctionBase::CORRECTION_DIFFERENCE && ! $base->isPositive()) {
                continue;
            }

            $rate = (float) $rule->rate * ($rule->per_month ? max(1, $monthsLate) : 1);
            $rate = $rule->maximum_rate === null ? $rate : min($rate, (float) $rule->maximum_rate);
            $amount = $rule->base === SanctionBase::FIXED
                ? MoneyFactory::fromDecimalString((string) $rule->rate)
                : LegacyRounding::ratio($base, number_format($rate, 6, '.', ''), 100);

            $minimum = null;
            $unitValue = $rule->minimum_fiscal_units === null ? null : ($rules->fiscalUnitValue)($rule, $input->filedOn->year);

            if ($unitValue !== null) {
                $minimum = LegacyRounding::ratio(MoneyFactory::fromDecimalString($unitValue), (string) $rule->minimum_fiscal_units, 1);
                $amount = Money::max($amount, $minimum);
            }

            $amount = LegacyRounding::toNearestThousand($amount);
            $override = $input->sanctionOverrides[$rule->id] ?? null;

            $results[] = new SanctionResult($rule->id, $rule->kind, $rule->financiero_code, $amount, $override['amount'] ?? $amount, [
                'rule' => $rule->name,
                'base' => $rule->base->value,
                'base_amount' => MoneyFactory::toDecimalString($base),
                'rate' => $rule->rate,
                'months_late' => $monthsLate,
                'applied_rate' => $rate,
                'minimum' => $minimum === null ? null : MoneyFactory::toDecimalString($minimum),
                'statute' => $rule->statute_reference,
            ], $override['reason'] ?? null);
        }

        $rulesById = collect($rules->sanctionRules)->keyBy('id');

        foreach ($input->extraSanctions as $extra) {
            $rule = $rulesById->get($extra['rule_id']);
            $results[] = new SanctionResult($extra['rule_id'], $rule?->kind ?? SanctionKind::OTHER, $rule?->financiero_code, $extra['amount'], $extra['amount'], [
                'rule' => $rule?->name,
                'typed' => true,
            ], $extra['reason']);
        }

        return $results;
    }

    /**
     * Whole months of delay, a fraction counting as a month (art. 641 ET:
     * "por cada mes o fracción de mes"). Zero when filed on time.
     */
    private function monthsLate(DeclarationInput $input): int
    {
        if ($input->dueOn === null || ! $input->filedOn->greaterThan($input->dueOn)) {
            return 0;
        }

        $months = ($input->filedOn->year - $input->dueOn->year) * 12 + $input->filedOn->month - $input->dueOn->month;

        return $input->filedOn->day > $input->dueOn->day ? $months + 1 : max(1, $months);
    }

    /**
     * Art. 644 ET: the higher amount to pay the correction yields, before
     * its own sanction.
     *
     * @param  array<int, LineResult>  $lines
     */
    private function correctionDifference(DeclarationInput $input, array $lines, Money $totalTax): Money
    {
        $amountToPay = $totalTax
            ->subtract($lines[FormLine::EXEMPTION->value]->amount)
            ->subtract($lines[FormLine::WITHHOLDINGS->value]->amount)
            ->subtract($lines[FormLine::SELF_WITHHOLDINGS->value]->amount)
            ->subtract($lines[FormLine::PRIOR_ADVANCE->value]->amount)
            ->add($lines[FormLine::NEXT_ADVANCE->value]->amount)
            ->subtract($lines[FormLine::PRIOR_FAVOR_BALANCE->value]->amount);

        return $amountToPay->subtract($input->previousAmountToPay ?? MoneyFactory::zero());
    }

    /**
     * Line 36: the percentage typed (Financiero's `id36p`) or the calendar's
     * for the payment date, of each concept that allows a discount.
     *
     * @param  list<array{concept: Concept, amount: Money}>  $components
     * @return array{0: Money, 1: list<array{concept: Concept, amount: Money, percentage: string}>}
     */
    private function discount(DeclarationInput $input, RuleSet $rules, array $components, Money $amountToPay): array
    {
        $percentage = $input->discountPercentage ?? $rules->discount?->percentage;

        if ($percentage === null || (float) $percentage === 0.0 || ! $amountToPay->isPositive()) {
            return [MoneyFactory::zero(), []];
        }

        $parts = [];

        foreach ($components as $component) {
            if ($component['concept']->applies_discount && $component['amount']->isPositive()) {
                $parts[] = ['concept' => $component['concept'], 'amount' => LegacyRounding::ratio($component['amount'], (string) $percentage, 100), 'percentage' => (string) $percentage];
            }
        }

        return [$this->sum($parts), $parts];
    }

    /**
     * Line 37. `PERCENTAGE`: the typed percentage of each concept that
     * accrues interest (Financiero's `id37p`). `DAILY`: late interest from
     * the due date to the payment date. `FROZEN`: none worked out here; an
     * imported amount is kept as a staff override.
     *
     * @param  list<array{concept: Concept, amount: Money}>  $components
     * @return array{0: Money, 1: list<array{concept: Concept, amount: Money, percentage?: string, explanation?: array<string, mixed>}>}
     */
    private function interest(DeclarationInput $input, RuleSet $rules, array $components, Money $amountToPay): array
    {
        $parts = [];
        $bearing = array_values(array_filter($components, fn (array $component): bool => $component['concept']->applies_interest && $component['amount']->isPositive()));

        if ($rules->interestMode === InterestMode::PERCENTAGE) {
            $percentage = $input->interestPercentage;

            if ($percentage === null || (float) $percentage === 0.0 || ! $amountToPay->isPositive()) {
                return [MoneyFactory::zero(), []];
            }

            foreach ($bearing as $component) {
                $parts[] = ['concept' => $component['concept'], 'amount' => LegacyRounding::ratio($component['amount'], $percentage, 100), 'percentage' => $percentage];
            }

            return [$this->sum($parts), $parts];
        }

        $paidOn = $input->paymentDate();

        if ($rules->interestMode === InterestMode::FROZEN || $input->dueOn === null || ! $paidOn->greaterThan($input->dueOn) || ! $amountToPay->isPositive()) {
            return [MoneyFactory::zero(), []];
        }

        // Only what is still owed bears interest: concepts first, up to line 35.
        $remaining = $amountToPay;

        foreach ($bearing as $component) {
            $base = Money::min($component['amount'], $remaining);

            if (! $base->isPositive()) {
                break;
            }

            $remaining = $remaining->subtract($base);
            $interest = ($rules->lateInterest)($base, $input->dueOn, $paidOn);
            $parts[] = ['concept' => $component['concept'], 'amount' => $interest['amount'], 'explanation' => ['base' => MoneyFactory::toDecimalString($base), ...$interest['explanation']]];
        }

        return [$this->sum($parts), $parts];
    }

    /**
     * How the declaration is booked: each concept, credit, advance, sanction,
     * discount and interest with its Financiero code and ledger concept.
     *
     * @param  array<int, LineResult>  $lines
     * @param  list<array{concept: Concept, amount: Money}>  $components
     * @param  list<SanctionResult>  $sanctions
     * @param  list<array{concept: Concept, amount: Money}>  $discountParts
     * @param  list<array{concept: Concept, amount: Money}>  $interestParts
     * @return list<PostingComponent>
     */
    private function postingComponents(array $lines, array $components, array $sanctions, array $discountParts, array $interestParts, Money $discount, Money $interest): array
    {
        $posting = [];

        foreach ($components as $component) {
            $concept = $component['concept'];
            $posting[] = new PostingComponent($concept->form_line, $concept->financiero_code, LedgerConcept::ICA, $component['amount'], $concept->name);
        }

        foreach ([FormLine::EXEMPTION, FormLine::WITHHOLDINGS, FormLine::SELF_WITHHOLDINGS, FormLine::PRIOR_ADVANCE, FormLine::PRIOR_FAVOR_BALANCE] as $line) {
            $posting[] = new PostingComponent($line, $line->defaultFinancieroCode(), LedgerConcept::ICA, $lines[$line->value]->amount->negative(), $line->label());
        }

        $posting[] = new PostingComponent(FormLine::NEXT_ADVANCE, FormLine::NEXT_ADVANCE->defaultFinancieroCode(), LedgerConcept::ICA, $lines[FormLine::NEXT_ADVANCE->value]->amount, FormLine::NEXT_ADVANCE->label());

        $posting = [...$posting, ...$this->sanctionComponents($lines, $sanctions)];

        foreach ($this->partsWithOverride($discountParts, $discount, $components, 'applies_discount') as $part) {
            $posting[] = new PostingComponent(FormLine::DISCOUNT, $part['concept']->discount_financiero_code, LedgerConcept::ICA, $part['amount']->negative(), 'Descuento '.$part['concept']->name, $part['concept']->financiero_code);
        }

        foreach ($this->partsWithOverride($interestParts, $interest, $components, 'applies_interest') as $part) {
            $posting[] = new PostingComponent(FormLine::INTEREST, $part['concept']->interest_financiero_code, LedgerConcept::ICA_INTEREST, $part['amount'], 'Intereses '.$part['concept']->name, $part['concept']->financiero_code);
        }

        $posting[] = new PostingComponent(FormLine::VOLUNTARY_PAYMENT, FormLine::VOLUNTARY_PAYMENT->defaultFinancieroCode(), LedgerConcept::ICA, $lines[FormLine::VOLUNTARY_PAYMENT->value]->amount, FormLine::VOLUNTARY_PAYMENT->label());

        return array_values(array_filter($posting, fn (PostingComponent $component): bool => ! $component->amount->isZero()));
    }

    /**
     * Each sanction as booked; when staff typed another line 31 total, it is
     * shared between them.
     *
     * @param  array<int, LineResult>  $lines
     * @param  list<SanctionResult>  $sanctions
     * @return list<PostingComponent>
     */
    private function sanctionComponents(array $lines, array $sanctions): array
    {
        $posting = [];
        $sanctionTotal = $lines[FormLine::SANCTIONS->value];
        $sanctionAmounts = $this->sharedOverride($sanctionTotal->amount, array_map(fn (SanctionResult $sanction): Money => $sanction->amount, $sanctions));

        foreach ($sanctions as $index => $sanction) {
            $posting[] = new PostingComponent(FormLine::SANCTIONS, $sanction->financieroCode ?? FormLine::SANCTIONS->defaultFinancieroCode(), LedgerConcept::ICA_SANCTION, $sanctionAmounts[$index], (string) ($sanction->explanation['rule'] ?? 'Sanción'));
        }

        if ($sanctions === [] && $sanctionTotal->amount->isPositive()) {
            $posting[] = new PostingComponent(FormLine::SANCTIONS, FormLine::SANCTIONS->defaultFinancieroCode(), LedgerConcept::ICA_SANCTION, $sanctionTotal->amount, FormLine::SANCTIONS->label());
        }

        return $posting;
    }

    /**
     * A withholding or self-withholding return: what was withheld (line
     * 25, the sum of its rows), sanctions on it (31), what is owed (33 and
     * 35), late interest (37) and the total rounded as on the annual form
     * (38 and 40). No discount applies. It is booked as Financiero's ReteICA
     * screen books it: the amount withheld under P11, sanctions under their
     * code, interest under P16.
     */
    private function calculateWithholding(DeclarationInput $input, RuleSet $rules): DeclarationResult
    {
        $lines = [];
        $set = function (FormLine $line, Money $amount, array $explanation = []) use (&$lines, $input): Money {
            $override = $input->overrides[$line->value] ?? null;
            $lines[$line->value] = new LineResult($line, $amount, $override['amount'] ?? $amount, $explanation, $override['reason'] ?? null);

            return $lines[$line->value]->amount;
        };

        // The annual lines the sanction rules read are zero on these returns.
        foreach (FormLine::inputs() as $line) {
            $set($line, MoneyFactory::zero());
        }

        $withheld = $set(FormLine::TOTAL_TAX, $input->totalWithheld(), ['formula' => 'Σ retenciones', 'rows' => count($input->withholdings)]);

        $sanctions = $this->sanctions($input, $rules, $withheld, $lines);
        $sanctionTotal = $set(FormLine::SANCTIONS, array_reduce($sanctions, fn (Money $carry, SanctionResult $sanction): Money => $carry->add($sanction->amount), MoneyFactory::zero()), ['sanctions' => count($sanctions)]);

        $balanceDue = $set(FormLine::BALANCE_DUE, $withheld->add($sanctionTotal), ['formula' => '25 + 31']);
        $set(FormLine::FAVOR_BALANCE, MoneyFactory::zero());
        $amountToPay = $set(FormLine::AMOUNT_TO_PAY, $balanceDue, ['formula' => '33']);

        [$interest, $explanation] = $this->withholdingInterest($input, $rules, $withheld, $amountToPay);
        $interest = $set(FormLine::INTEREST, $interest, $explanation);

        $beforeRounding = $amountToPay->add($interest);
        $totalToPay = LegacyRounding::toNearestThousandHalfUp($beforeRounding);
        $totalToPay = $totalToPay->isNegative() ? MoneyFactory::zero() : $totalToPay;
        $set(FormLine::TOTAL_TO_PAY, $totalToPay, ['formula' => 'round(35 + 37, -3)']);
        $total = $set(FormLine::TOTAL_WITH_VOLUNTARY, $totalToPay, ['formula' => '38']);

        $components = [
            new PostingComponent(FormLine::TOTAL_TAX, self::WITHHELD_FINANCIERO_CODE, LedgerConcept::ICA, $lines[FormLine::TOTAL_TAX->value]->amount, $rules->formType->lineLabel(FormLine::TOTAL_TAX)),
            ...$this->sanctionComponents($lines, $sanctions),
            new PostingComponent(FormLine::INTEREST, self::INTEREST_FINANCIERO_CODE, LedgerConcept::ICA_INTEREST, $interest, 'Intereses de mora', self::WITHHELD_FINANCIERO_CODE),
        ];

        $kept = array_map(fn (FormLine $line): int => $line->value, $rules->formType->lines() ?? FormLine::cases());
        $lines = array_intersect_key($lines, array_flip($kept));
        ksort($lines);

        return new DeclarationResult(
            lines: $lines,
            activities: [],
            sanctions: $sanctions,
            components: array_values(array_filter($components, fn (PostingComponent $component): bool => ! $component->amount->isZero())),
            roundingAdjustment: $totalToPay->subtract($beforeRounding),
            total: $total,
        );
    }

    /**
     * Line 37 of a withholding return: the typed percentage of what was
     * withheld, or late interest on it from the due date to the payment
     * date.
     *
     * @return array{0: Money, 1: array<string, mixed>}
     */
    private function withholdingInterest(DeclarationInput $input, RuleSet $rules, Money $withheld, Money $amountToPay): array
    {
        if (! $withheld->isPositive() || ! $amountToPay->isPositive()) {
            return [MoneyFactory::zero(), []];
        }

        if ($rules->interestMode === InterestMode::PERCENTAGE) {
            $percentage = $input->interestPercentage;

            return $percentage === null || (float) $percentage === 0.0
                ? [MoneyFactory::zero(), []]
                : [LegacyRounding::ratio($withheld, $percentage, 100), ['percentage' => $percentage]];
        }

        $paidOn = $input->paymentDate();

        if ($rules->interestMode === InterestMode::FROZEN || $input->dueOn === null || ! $paidOn->greaterThan($input->dueOn)) {
            return [MoneyFactory::zero(), []];
        }

        $interest = ($rules->lateInterest)(Money::min($withheld, $amountToPay), $input->dueOn, $paidOn);

        return [$interest['amount'], $interest['explanation']];
    }

    /**
     * The parts of a discount or interest line, shared again when staff typed
     * another total. With no part calculated, the typed total goes to the
     * first concept that allows it, or the first concept.
     *
     * @param  list<array{concept: Concept, amount: Money}>  $parts
     * @param  list<array{concept: Concept, amount: Money}>  $components
     * @return list<array{concept: Concept, amount: Money}>
     */
    private function partsWithOverride(array $parts, Money $declared, array $components, string $flag): array
    {
        if ($declared->isZero()) {
            return [];
        }

        if ($parts === []) {
            $concept = collect($components)->first(fn (array $component): bool => $component['concept']->{$flag})['concept'] ?? $components[0]['concept'] ?? null;

            return $concept === null ? [] : [['concept' => $concept, 'amount' => $declared]];
        }

        $amounts = $this->sharedOverride($declared, array_map(fn (array $part): Money => $part['amount'], $parts));

        return array_map(fn (array $part, Money $amount): array => ['concept' => $part['concept'], 'amount' => $amount], $parts, $amounts);
    }

    /**
     * @param  list<Money>  $calculated
     * @return list<Money>
     */
    private function sharedOverride(Money $declared, array $calculated): array
    {
        if ($calculated === []) {
            return [];
        }

        $sum = array_reduce($calculated, fn (Money $carry, Money $amount): Money => $carry->add($amount), MoneyFactory::zero());

        if ($sum->equals($declared)) {
            return $calculated;
        }

        $ratios = $sum->isZero() ? array_fill(0, count($calculated), '1') : array_map(fn (Money $amount): string => MoneyFactory::toDecimalString($amount), $calculated);

        return array_values($declared->allocate($ratios));
    }

    /**
     * @param  list<array{amount: Money}>  $parts
     */
    private function sum(array $parts): Money
    {
        return array_reduce($parts, fn (Money $carry, array $part): Money => $carry->add($part['amount']), MoneyFactory::zero());
    }

    /**
     * @param  list<array{concept: Concept, amount: Money, percentage?: string, explanation?: array<string, mixed>}>  $parts
     * @return list<array<string, mixed>>
     */
    private function explainParts(array $parts): array
    {
        return array_map(fn (array $part): array => [
            'concept' => $part['concept']->code,
            'amount' => MoneyFactory::toDecimalString($part['amount']),
            'percentage' => $part['percentage'] ?? null,
            ...($part['explanation'] ?? []),
        ], $parts);
    }
}
