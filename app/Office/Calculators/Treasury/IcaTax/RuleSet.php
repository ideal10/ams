<?php

namespace App\Office\Calculators\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Models\Treasury\IcaTax\Concept;
use App\Office\Models\Treasury\IcaTax\Discount;
use App\Office\Models\Treasury\IcaTax\SanctionRule;
use Carbon\CarbonInterface;
use Closure;
use Money\Money;

/**
 * The rules one declaration is calculated with, resolved by
 * `IcaRuleResolver` (or built by hand in tests): the active concepts with
 * their rates loaded, the sanction rules in force, the discount for the
 * payment date, and how interest and fiscal units are worked out.
 */
final readonly class RuleSet
{
    /**
     * @param  list<Concept>  $concepts  with `rates` loaded
     * @param  list<SanctionRule>  $sanctionRules
     * @param  Closure(Money, CarbonInterface, CarbonInterface): array{amount: Money, explanation: array<string, mixed>}  $lateInterest
     * @param  Closure(SanctionRule, int): (string|null)  $fiscalUnitValue  the value of the rule's fiscal unit for a year
     */
    public function __construct(
        public FormType $formType,
        public int $fiscalYear,
        public bool $roundActivityTax,
        public InterestMode $interestMode,
        public array $concepts,
        public array $sanctionRules,
        public ?Discount $discount,
        public Closure $lateInterest,
        public Closure $fiscalUnitValue,
    ) {}

    /**
     * What the declaration stores to explain itself later.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'form_type' => $this->formType->value,
            'fiscal_year' => $this->fiscalYear,
            'round_activity_tax' => $this->roundActivityTax,
            'interest_mode' => $this->interestMode->value,
            'concepts' => array_map(fn (Concept $concept): array => [
                'id' => $concept->id,
                'code' => $concept->code,
                'name' => $concept->name,
                'form_line' => $concept->form_line->value,
                'base' => $concept->base->value,
                'rounding' => $concept->rounding->value,
                'applies_discount' => $concept->applies_discount,
                'applies_interest' => $concept->applies_interest,
                'financiero_code' => $concept->financiero_code,
                'rates' => $concept->rates->map(fn ($rate): array => $rate->only([
                    'id', 'valid_from_year', 'valid_to_year', 'rate', 'divisor', 'minimum_amount', 'minimum_without_base',
                    'maximum_amount', 'filters', 'statute_reference', 'priority',
                ]))->all(),
            ], $this->concepts),
            'sanction_rules' => array_map(fn (SanctionRule $rule): array => $rule->only([
                'id', 'kind', 'name', 'base', 'rate', 'per_month', 'maximum_rate', 'minimum_fiscal_units', 'financiero_code', 'statute_reference',
            ]), $this->sanctionRules),
            'discount' => $this->discount?->only(['id', 'paid_until', 'percentage', 'statute_reference']),
        ];
    }
}
