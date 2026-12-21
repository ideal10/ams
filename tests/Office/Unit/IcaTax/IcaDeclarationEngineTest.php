<?php

namespace Tests\Office\Unit\IcaTax;

use App\Office\Calculators\Treasury\IcaTax\ActivityInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationResult;
use App\Office\Calculators\Treasury\IcaTax\IcaDeclarationEngine;
use App\Office\Calculators\Treasury\IcaTax\PostingComponent;
use App\Office\Calculators\Treasury\IcaTax\RuleSet;
use App\Office\Calculators\Treasury\IcaTax\TaxpayerProfile;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\ConceptBase;
use App\Office\Enums\Treasury\IcaTax\ConceptRounding;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Enums\Treasury\IcaTax\SanctionBase;
use App\Office\Enums\Treasury\IcaTax\SanctionKind;
use App\Office\Models\Treasury\IcaTax\Concept;
use App\Office\Models\Treasury\IcaTax\ConceptRate;
use App\Office\Models\Treasury\IcaTax\SanctionRule;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Money\Money;
use Tests\TestCase;

/**
 * The engine with the seeded legacy concepts reproduces Financiero's
 * `teso-industria.php` lines 8 to 40 (worked examples computed by hand with
 * its formulas), and applies the dated rules the legacy screen left to the
 * clerk.
 */
class IcaDeclarationEngineTest extends TestCase
{
    private IcaDeclarationEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->engine = new IcaDeclarationEngine;
    }

    public function test_reproduces_the_legacy_form_lines_8_to_40(): void
    {
        $result = $this->engine->calculate($this->legacyInput(), $this->legacyRules());

        $this->assertSame([
            8 => '120000000.00', 9 => '20000000.00', 10 => '100000000.00', 11 => '5000000.00', 12 => '0.00', 13 => '0.00',
            14 => '0.00', 15 => '0.00', 16 => '95000000.00', 17 => '665000.00', 18 => '0.00', 19 => '0.00',
            20 => '665000.00', 21 => '100000.00', 22 => '0.00', 23 => '13000.00', 24 => '0.00', 25 => '778000.00',
            26 => '0.00', 27 => '50000.00', 28 => '0.00', 29 => '30000.00', 30 => '40000.00', 31 => '0.00', 32 => '0.00',
            33 => '738000.00', 34 => '0.00', 35 => '738000.00', 36 => '66500.00', 37 => '19450.00', 38 => '691000.00',
            39 => '0.00', 40 => '691000.00',
        ], $result->amounts());
    }

    public function test_activity_tax_is_rounded_to_the_thousand_only_when_the_year_says_so(): void
    {
        $input = $this->legacyInput(activities: [new ActivityInput('4711', 'COMERCIO', '7', MoneyFactory::fromDecimalString('95123456'))]);

        $this->assertSame('665864.19', $this->line($this->engine->calculate($input, $this->legacyRules()), FormLine::ACTIVITIES_TAX));
        $this->assertSame('666000.00', $this->line($this->engine->calculate($input, $this->legacyRules(roundActivityTax: true)), FormLine::ACTIVITIES_TAX));
        $this->assertSame('666000.00', $this->line($this->engine->calculate($input, $this->legacyRules()), FormLine::ICA_TAX));
    }

    public function test_the_minimum_applies_even_with_no_income_as_in_legacy(): void
    {
        $input = new DeclarationInput(CalculationMode::AUTOMATIC, $this->profile(), CarbonImmutable::parse('2025-03-01'));

        $result = $this->engine->calculate($input, $this->legacyRules());

        $this->assertSame('500000.00', $this->line($result, FormLine::ICA_TAX));
        $this->assertSame('75000.00', $this->line($result, FormLine::SIGNS_AND_BILLBOARDS));
        $this->assertSame('10000.00', $this->line($result, FormLine::FIRE_DEPARTMENT));
        $this->assertSame('585000.00', $this->line($result, FormLine::TOTAL_WITH_VOLUNTARY));
        $this->assertTrue($result->lines[FormLine::ICA_TAX->value]->explanation['concepts'][0]['minimum_applied']);
    }

    public function test_the_minimum_can_be_left_off_for_a_return_with_no_income(): void
    {
        $input = new DeclarationInput(CalculationMode::AUTOMATIC, $this->profile(), CarbonImmutable::parse('2025-03-01'));

        $result = $this->engine->calculate($input, $this->legacyRules(minimumWithoutBase: false));

        $this->assertSame('0.00', $this->line($result, FormLine::ICA_TAX));
        $this->assertSame('0.00', $this->line($result, FormLine::TOTAL_WITH_VOLUNTARY));
    }

    public function test_signs_are_charged_only_to_taxpayers_with_signs(): void
    {
        $result = $this->engine->calculate($this->legacyInput(profile: $this->profile(hasSigns: false)), $this->legacyRules());

        $this->assertSame('0.00', $this->line($result, FormLine::SIGNS_AND_BILLBOARDS));
    }

    public function test_manual_mode_takes_the_typed_taxes_without_the_minimum(): void
    {
        $input = new DeclarationInput(CalculationMode::MANUAL, $this->profile(), CarbonImmutable::parse('2025-03-01'), manualAmounts: [
            20 => MoneyFactory::fromDecimalString('120000'),
            21 => MoneyFactory::fromDecimalString('18000'),
            23 => MoneyFactory::fromDecimalString('2000'),
        ]);

        $result = $this->engine->calculate($input, $this->legacyRules());

        $this->assertSame('120000.00', $this->line($result, FormLine::ICA_TAX));
        $this->assertSame('140000.00', $this->line($result, FormLine::TOTAL_TAX));
        $this->assertSame('140000.00', $this->line($result, FormLine::TOTAL_WITH_VOLUNTARY));
    }

    public function test_a_favor_balance_pays_nothing(): void
    {
        $input = $this->legacyInput(amounts: [27 => '900000']);

        $result = $this->engine->calculate($input, $this->legacyRules());

        $this->assertSame('0.00', $this->line($result, FormLine::BALANCE_DUE));
        $this->assertSame('112000.00', $this->line($result, FormLine::FAVOR_BALANCE));
        $this->assertSame('0.00', $this->line($result, FormLine::DISCOUNT));
        $this->assertSame('0.00', $this->line($result, FormLine::INTEREST));
        $this->assertSame('0.00', $this->line($result, FormLine::TOTAL_WITH_VOLUNTARY));
    }

    public function test_staff_overrides_are_kept_with_their_reason_and_the_calculated_amount(): void
    {
        $input = $this->legacyInput(overrides: [23 => ['amount' => MoneyFactory::fromDecimalString('20000'), 'reason' => 'Acuerdo 018']]);

        $result = $this->engine->calculate($input, $this->legacyRules());
        $line = $result->lines[FormLine::FIRE_DEPARTMENT->value];

        $this->assertSame(['13000.00', '20000.00', 'Acuerdo 018'], [MoneyFactory::toDecimalString($line->calculated), MoneyFactory::toDecimalString($line->amount), $line->overrideReason]);
        $this->assertSame('785000.00', $this->line($result, FormLine::TOTAL_TAX));
    }

    public function test_late_filing_is_sanctioned_per_month_or_fraction_with_the_minimum(): void
    {
        $input = $this->legacyInput(filedOn: '2025-06-15', dueOn: '2025-04-30');
        $rule = $this->lateFilingRule();

        $withoutMinimum = $this->engine->calculate($input, $this->legacyRules(sanctionRules: [$rule]));
        $this->assertSame('78000.00', $this->line($withoutMinimum, FormLine::SANCTIONS));
        $this->assertSame(2, $withoutMinimum->sanctions[0]->explanation['months_late']);

        $rule->minimum_fiscal_units = '10';
        $withMinimum = $this->engine->calculate($input, $this->legacyRules(sanctionRules: [$rule], fiscalUnitValue: '49799'));
        $this->assertSame('498000.00', $this->line($withMinimum, FormLine::SANCTIONS));
    }

    public function test_a_return_filed_on_time_has_no_late_filing_sanction(): void
    {
        $result = $this->engine->calculate($this->legacyInput(filedOn: '2025-04-30', dueOn: '2025-04-30'), $this->legacyRules(sanctionRules: [$this->lateFilingRule()]));

        $this->assertSame('0.00', $this->line($result, FormLine::SANCTIONS));
        $this->assertSame([], $result->sanctions);
    }

    public function test_a_correction_is_sanctioned_on_the_higher_amount_to_pay(): void
    {
        $rule = new SanctionRule(['kind' => SanctionKind::CORRECTION, 'name' => 'Corrección', 'base' => SanctionBase::CORRECTION_DIFFERENCE, 'rate' => '10', 'per_month' => false, 'financiero_code' => '00']);
        $rule->id = 2;
        $input = $this->legacyInput()->withDates(CarbonImmutable::parse('2025-03-01'), null, null, MoneyFactory::fromDecimalString('600000'));

        $result = $this->engine->calculate($input, $this->legacyRules(sanctionRules: [$rule]));

        // 778,000 - 50,000 - 30,000 + 40,000 = 738,000; 10 % of 138,000 = 13,800, rounded to the thousand.
        $this->assertSame('14000.00', $this->line($result, FormLine::SANCTIONS));
    }

    public function test_daily_interest_runs_from_the_due_date_on_what_is_owed(): void
    {
        $input = $this->legacyInput(filedOn: '2025-06-15', dueOn: '2025-04-30', interestPercentage: null);

        $result = $this->engine->calculate($input, $this->legacyRules(interestMode: InterestMode::DAILY));

        // The stub charges 1 % of each base: 665,000 + 73,000 (line 35 is 738,000, so avisos only bears 73,000).
        $this->assertSame('7380.00', $this->line($result, FormLine::INTEREST));
    }

    public function test_the_posting_components_add_up_to_the_total(): void
    {
        $result = $this->engine->calculate($this->legacyInput(), $this->legacyRules());

        $sum = array_reduce($result->components, fn (Money $carry, PostingComponent $component): Money => $carry->add($component->amount), MoneyFactory::zero());

        $this->assertSame('691000.00', MoneyFactory::toDecimalString($sum->add($result->roundingAdjustment)));
        $this->assertSame(
            ['04' => '665000.00', '05' => '100000.00', '06' => '13000.00', 'P11' => '-50000.00', 'P13' => '-30000.00', 'P12' => '40000.00', 'P14' => '-66500.00', 'P16' => '16625.00', 'P17' => '2500.00', 'P04' => '325.00'],
            collect($result->components)->mapWithKeys(fn (PostingComponent $component) => [$component->financieroCode => MoneyFactory::toDecimalString($component->amount)])->all(),
        );
    }

    /**
     * Income 120 M, 20 M outside, 5 M returns; one activity at 7 per mil;
     * 50,000 withheld, 30,000 prior advance, 40,000 next advance; 10 %
     * discount on ICA only, 2.5 % interest on all three taxes.
     *
     * @param  array<int, string>  $amounts
     * @param  list<ActivityInput>|null  $activities
     * @param  array<int, array{amount: Money, reason: string}>  $overrides
     */
    private function legacyInput(
        array $amounts = [],
        ?array $activities = null,
        ?TaxpayerProfile $profile = null,
        array $overrides = [],
        string $filedOn = '2025-03-01',
        ?string $dueOn = null,
        ?string $interestPercentage = '2.5',
    ): DeclarationInput {
        $typed = array_replace([8 => '120000000', 9 => '20000000', 11 => '5000000', 27 => '50000', 29 => '30000', 30 => '40000'], $amounts);

        return new DeclarationInput(
            CalculationMode::AUTOMATIC,
            $profile ?? $this->profile(),
            CarbonImmutable::parse($filedOn),
            amounts: array_map(fn (string $amount): Money => MoneyFactory::fromDecimalString($amount), $typed),
            activities: $activities ?? [new ActivityInput('4711', 'COMERCIO AL POR MENOR', '7', MoneyFactory::fromDecimalString('95000000'))],
            overrides: $overrides,
            discountPercentage: '10',
            interestPercentage: $interestPercentage,
            dueOn: $dueOn === null ? null : CarbonImmutable::parse($dueOn),
        );
    }

    private function profile(bool $hasSigns = true): TaxpayerProfile
    {
        return new TaxpayerProfile('ordinary', 'legal', 1, $hasSigns, '900123456');
    }

    /**
     * Financiero's defaults: line 20 from the activities with a 500,000
     * minimum, avisos 15 % of line 20 (signs only), bomberil 2 % of line 20.
     *
     * @param  list<SanctionRule>  $sanctionRules
     */
    private function legacyRules(
        bool $roundActivityTax = false,
        bool $minimumWithoutBase = true,
        array $sanctionRules = [],
        ?string $fiscalUnitValue = null,
        InterestMode $interestMode = InterestMode::PERCENTAGE,
    ): RuleSet {
        return new RuleSet(
            formType: FormType::ANNUAL,
            fiscalYear: 2024,
            roundActivityTax: $roundActivityTax,
            interestMode: $interestMode,
            concepts: [
                $this->concept(1, 'ica', FormLine::ICA_TAX, ConceptBase::ACTIVITY_TAX, ['04', 'P14', 'P16'], true, new ConceptRate([
                    'valid_from_year' => 2020, 'rate' => '100', 'divisor' => 100, 'minimum_amount' => '500000', 'minimum_without_base' => $minimumWithoutBase,
                ])),
                $this->concept(2, 'avisos', FormLine::SIGNS_AND_BILLBOARDS, ConceptBase::ICA_TAX, ['05', 'P15', 'P17'], false, new ConceptRate([
                    'valid_from_year' => 2020, 'rate' => '15', 'divisor' => 100, 'filters' => ['has_signs' => true],
                ])),
                $this->concept(3, 'bomberil', FormLine::FIRE_DEPARTMENT, ConceptBase::ICA_TAX, ['06', 'P10', 'P04'], false, new ConceptRate([
                    'valid_from_year' => 2020, 'rate' => '2', 'divisor' => 100,
                ])),
            ],
            sanctionRules: $sanctionRules,
            discount: null,
            lateInterest: fn (Money $base, CarbonInterface $from, CarbonInterface $to): array => [
                'amount' => $base->multiply('0.01', Money::ROUND_HALF_UP),
                'explanation' => ['stub' => true],
            ],
            fiscalUnitValue: fn (SanctionRule $rule, int $year): ?string => $fiscalUnitValue,
        );
    }

    /**
     * @param  array{0: string, 1: string, 2: string}  $codes
     */
    private function concept(int $id, string $code, FormLine $line, ConceptBase $base, array $codes, bool $appliesDiscount, ConceptRate $rate): Concept
    {
        $concept = new Concept([
            'code' => $code,
            'name' => mb_strtoupper($code),
            'form_line' => $line,
            'base' => $base,
            'rounding' => ConceptRounding::NEAREST_THOUSAND,
            'applies_discount' => $appliesDiscount,
            'applies_interest' => true,
            'financiero_code' => $codes[0],
            'discount_financiero_code' => $codes[1],
            'interest_financiero_code' => $codes[2],
            'sort_order' => $id,
            'is_active' => true,
        ]);
        $concept->id = $id;
        $concept->setRelation('rates', collect([$rate]));

        return $concept;
    }

    private function lateFilingRule(): SanctionRule
    {
        $rule = new SanctionRule([
            'kind' => SanctionKind::LATE_FILING, 'name' => 'Extemporaneidad', 'base' => SanctionBase::TOTAL_TAX, 'rate' => '5',
            'per_month' => true, 'maximum_rate' => '100', 'financiero_code' => '00',
        ]);
        $rule->id = 1;

        return $rule;
    }

    private function line(DeclarationResult $result, FormLine $line): string
    {
        return MoneyFactory::toDecimalString($result->line($line));
    }
}
