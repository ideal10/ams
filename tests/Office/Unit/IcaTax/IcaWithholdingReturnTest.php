<?php

namespace Tests\Office\Unit\IcaTax;

use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationResult;
use App\Office\Calculators\Treasury\IcaTax\IcaDeclarationEngine;
use App\Office\Calculators\Treasury\IcaTax\PostingComponent;
use App\Office\Calculators\Treasury\IcaTax\RuleSet;
use App\Office\Calculators\Treasury\IcaTax\TaxpayerProfile;
use App\Office\Calculators\Treasury\IcaTax\WithholdingInput;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Enums\Treasury\IcaTax\SanctionBase;
use App\Office\Enums\Treasury\IcaTax\SanctionKind;
use App\Office\Models\Treasury\IcaTax\SanctionRule;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Money\Money;
use Tests\TestCase;

/**
 * Withholding and self-withholding returns through the engine: line 25 is
 * the sum of the rows (typed, or base times rate per mil), then sanctions,
 * interest and the rounded total, booked under P11, the sanction code and
 * P16 as Financiero's ReteICA screen books them. Also the prefill of lines
 * 27, 28, 29 and 32 on the input.
 */
class IcaWithholdingReturnTest extends TestCase
{
    public function test_a_withholding_return_adds_up_its_rows(): void
    {
        $result = (new IcaDeclarationEngine)->calculate($this->input(), $this->rules());

        $this->assertSame([25, 31, 33, 34, 35, 37, 38, 40], array_keys($result->lines));
        $this->assertSame('370000.00', $this->line($result, FormLine::TOTAL_TAX));
        $this->assertSame('0.00', $this->line($result, FormLine::INTEREST));
        $this->assertSame('370000.00', $this->line($result, FormLine::TOTAL_WITH_VOLUNTARY));
        $this->assertSame(['P11' => '370000.00'], $this->components($result));
    }

    public function test_a_late_withholding_return_is_sanctioned_and_bears_interest(): void
    {
        $input = $this->input(filedOn: '2025-03-15', dueOn: '2025-02-28');

        $result = (new IcaDeclarationEngine)->calculate($input, $this->rules([$this->lateFilingRule()], InterestMode::DAILY));

        // 5 % of 370,000 for one month = 18,500, to the thousand 19,000; the stub interest is 1 % of 370,000.
        $this->assertSame('19000.00', $this->line($result, FormLine::SANCTIONS));
        $this->assertSame('389000.00', $this->line($result, FormLine::AMOUNT_TO_PAY));
        $this->assertSame('3700.00', $this->line($result, FormLine::INTEREST));
        $this->assertSame('393000.00', $this->line($result, FormLine::TOTAL_TO_PAY));
        $this->assertSame(['P11' => '370000.00', '00' => '19000.00', 'P16' => '3700.00'], $this->components($result));

        $sum = array_reduce($result->components, fn (Money $carry, PostingComponent $component): Money => $carry->add($component->amount), MoneyFactory::zero());
        $this->assertSame('393000.00', MoneyFactory::toDecimalString($sum->add($result->roundingAdjustment)));
    }

    public function test_interest_by_percentage_applies_to_what_was_withheld(): void
    {
        $input = new DeclarationInput(CalculationMode::MANUAL, $this->profile(), CarbonImmutable::parse('2025-03-01'), interestPercentage: '2', withholdings: $this->rows());

        $result = (new IcaDeclarationEngine)->calculate($input, $this->rules());

        $this->assertSame('7400.00', $this->line($result, FormLine::INTEREST));
        $this->assertSame('377000.00', $this->line($result, FormLine::TOTAL_TO_PAY));
    }

    public function test_withholdings_and_prefill_survive_being_stored(): void
    {
        $input = $this->input()->withPrefill([27 => MoneyFactory::fromDecimalString('1000'), 29 => MoneyFactory::fromDecimalString('0')]);

        $restored = DeclarationInput::fromArray(json_decode(json_encode($input->toArray()), true));

        $this->assertEquals($input->toArray(), $restored->toArray());
        $this->assertSame('370000.00', MoneyFactory::toDecimalString($restored->totalWithheld()));
        $this->assertSame('70000.00', MoneyFactory::toDecimalString($restored->withholdings[1]->withheld()));
    }

    public function test_prefill_fills_blank_lines_and_flags_typed_ones_that_differ(): void
    {
        $input = new DeclarationInput(CalculationMode::AUTOMATIC, $this->profile(), CarbonImmutable::parse('2025-03-01'), amounts: [
            FormLine::SELF_WITHHOLDINGS->value => MoneyFactory::fromDecimalString('5000'),
        ]);

        $prefilled = $input->withPrefill([
            FormLine::WITHHOLDINGS->value => MoneyFactory::fromDecimalString('120000'),
            FormLine::SELF_WITHHOLDINGS->value => MoneyFactory::fromDecimalString('8000'),
            FormLine::PRIOR_ADVANCE->value => MoneyFactory::zero(),
        ]);

        $this->assertSame('120000.00', MoneyFactory::toDecimalString($prefilled->amount(FormLine::WITHHOLDINGS)));
        $this->assertSame('5000.00', MoneyFactory::toDecimalString($prefilled->amount(FormLine::SELF_WITHHOLDINGS)));
        $this->assertArrayNotHasKey(FormLine::PRIOR_ADVANCE->value, $prefilled->amounts);
        $this->assertSame([FormLine::SELF_WITHHOLDINGS->value], array_keys($prefilled->editedPrefills()));
    }

    public function test_simple_is_not_a_return_ams_takes(): void
    {
        $this->assertFalse(FormType::SIMPLE->isFileable());
        $this->assertNotContains(FormType::SIMPLE, FormType::fileable());
        $this->assertSame('Total retenciones practicadas en el período', FormType::WITHHOLDING->lineLabel(FormLine::TOTAL_TAX));
    }

    private function input(string $filedOn = '2025-03-01', ?string $dueOn = null): DeclarationInput
    {
        return new DeclarationInput(
            CalculationMode::MANUAL,
            $this->profile(),
            CarbonImmutable::parse($filedOn),
            dueOn: $dueOn === null ? null : CarbonImmutable::parse($dueOn),
            withholdings: $this->rows(),
        );
    }

    /**
     * @return list<WithholdingInput>
     */
    private function rows(): array
    {
        return [
            new WithholdingInput('800111222', 'PROVEEDOR UNO', MoneyFactory::fromDecimalString('300000')),
            new WithholdingInput('1010101', 'PROVEEDOR DOS', base: MoneyFactory::fromDecimalString('10000000'), ratePerMil: '7'),
        ];
    }

    private function profile(): TaxpayerProfile
    {
        return new TaxpayerProfile('ordinary', 'legal', 1, false, '900123456');
    }

    /**
     * @param  list<SanctionRule>  $sanctionRules
     */
    private function rules(array $sanctionRules = [], InterestMode $interestMode = InterestMode::PERCENTAGE): RuleSet
    {
        return new RuleSet(
            formType: FormType::WITHHOLDING,
            fiscalYear: 2025,
            roundActivityTax: false,
            interestMode: $interestMode,
            concepts: [],
            sanctionRules: $sanctionRules,
            discount: null,
            lateInterest: fn (Money $base, CarbonInterface $from, CarbonInterface $to): array => [
                'amount' => $base->multiply('0.01', Money::ROUND_HALF_UP),
                'explanation' => ['stub' => true],
            ],
            fiscalUnitValue: fn (SanctionRule $rule, int $year): ?string => null,
        );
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

    /**
     * @return array<string, string>
     */
    private function components(DeclarationResult $result): array
    {
        return collect($result->components)->mapWithKeys(fn (PostingComponent $component) => [$component->financieroCode => MoneyFactory::toDecimalString($component->amount)])->all();
    }

    private function line(DeclarationResult $result, FormLine $line): string
    {
        return MoneyFactory::toDecimalString($result->line($line));
    }
}
