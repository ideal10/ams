<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Office\Calculators\Treasury\IcaTax\RuleSet;
use App\Office\Calculators\Treasury\PropertyTax\LateInterestCalculator;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Models\Treasury\IcaTax\Concept;
use App\Office\Models\Treasury\IcaTax\Discount;
use App\Office\Models\Treasury\IcaTax\SanctionRule;
use App\Office\Models\Treasury\IcaTax\YearSetting;
use App\Office\Support\LocalDate;
use Carbon\CarbonInterface;
use Money\Money;

/**
 * Reads the rules a declaration is calculated with from the entity's ICA
 * settings. Only active concepts that Financiero confirmed have accounts
 * take part.
 */
class IcaRuleResolver
{
    public function resolve(FormType $formType, int $fiscalYear, CarbonInterface $paidOn, ?InterestMode $interestMode = null): RuleSet
    {
        $settings = YearSetting::forYear($fiscalYear);

        return new RuleSet(
            formType: $formType,
            fiscalYear: $fiscalYear,
            roundActivityTax: $settings->round_activity_tax,
            interestMode: $interestMode ?? $settings->interest_mode,
            concepts: Concept::query()
                ->where('is_active', true)
                ->whereNotNull('financiero_account_confirmed_at')
                ->with('rates')
                ->orderBy('sort_order')
                ->get()
                ->all(),
            sanctionRules: SanctionRule::query()
                ->where('is_active', true)
                ->where('valid_from_year', '<=', $fiscalYear)
                ->where(fn ($query) => $query->whereNull('valid_to_year')->orWhere('valid_to_year', '>=', $fiscalYear))
                ->orderBy('id')
                ->get()
                ->all(),
            discount: Discount::forPayment($formType, $fiscalYear, $paidOn),
            lateInterest: function (Money $base, CarbonInterface $from, CarbonInterface $to): array {
                // Calendar days, as the instants the calculator takes: at midnight UTC the 1st would still take last month's rate.
                $calculator = LateInterestCalculator::fromDates(LocalDate::startOfDay($from->toDateString()), LocalDate::startOfDay($to->toDateString()));

                return [
                    'amount' => $calculator->calculate($base),
                    'explanation' => [
                        'from' => $from->toDateString(),
                        'to' => $to->toDateString(),
                        'days' => $calculator->getDaysOfDelay(),
                        'daily_rate' => $calculator->getDailyRate(),
                    ],
                ];
            },
            fiscalUnitValue: fn (SanctionRule $rule, int $year): ?string => $rule->fiscalUnit?->values()
                ->where('applies_in_year', '<=', $year)
                ->orderByDesc('applies_in_year')
                ->value('value'),
        );
    }
}
