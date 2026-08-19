<?php

namespace Tests\Private\Unit;

use App\Private\Calculators\Treasury\ICATax\ActivityDetailCalculator;
use App\Private\Calculators\Treasury\ICATax\ActivityInput;
use App\Private\Calculators\Treasury\ICATax\BillboardAndFireDepartmentCalculator;
use App\Private\Calculators\Treasury\ICATax\CalculationContext;
use App\Private\Calculators\Treasury\ICATax\DeclarationCalculator;
use App\Private\Calculators\Treasury\ICATax\DiscountAndInterestCalculator;
use App\Private\Calculators\Treasury\ICATax\IcaTaxCalculator;
use App\Private\Calculators\Treasury\ICATax\LegacyRounding;
use App\Private\Calculators\Treasury\ICATax\ManualDeclarationValues;
use App\Private\Calculators\Treasury\ICATax\RateApplicability;
use App\Private\Calculators\Treasury\ICATax\SanctionInput;
use App\Private\Calculators\Treasury\ICATax\TaxableBaseCalculator;
use App\Private\Calculators\Treasury\ICATax\TaxableBaseInput;
use App\Private\Enums\Treasury\ICATax\DeclarationCalculationMode;
use App\Private\Models\Treasury\ICATax\Concept;
use App\Private\Models\Treasury\ICATax\EconomicActivity;
use App\Private\Models\Treasury\ICATax\Sanction;
use App\Private\Services\Treasury\ICATaxCalculationService;
use App\Private\Support\Money\MoneyFactory;
use Money\Money;
use Tests\TenantTestCase;

class ICATaxCalculationTest extends TenantTestCase
{
    private function money(string $amount): Money
    {
        return MoneyFactory::fromDecimalString($amount);
    }

    public function test_taxable_base_calculator_derives_income_in_municipality_and_taxable_base(): void
    {
        $result = (new TaxableBaseCalculator)->calculate(new TaxableBaseInput(
            grossIncome: $this->money('1000000'),
            incomeOutsideMunicipality: $this->money('100000'),
            returnsRebatesDiscounts: $this->money('10000'),
            exportIncome: $this->money('20000'),
            fixedAssetSalesIncome: $this->money('0'),
            excludedIncome: $this->money('0'),
            exemptIncome: $this->money('0'),
        ));

        $this->assertSame('900000.00', MoneyFactory::toDecimalString($result->incomeInMunicipality));
        $this->assertSame('870000.00', MoneyFactory::toDecimalString($result->taxableBase));
    }

    public function test_activity_detail_calculator_applies_per_mille_rate_and_rounds_to_thousand(): void
    {
        $activity = new EconomicActivity(['code' => '4711', 'rate' => 10]);

        $result = (new ActivityDetailCalculator)->calculate(new ActivityInput(
            economicActivity: $activity,
            declaredIncome: $this->money('1000000'),
            rate: 10.0,
        ));

        // (10/1000) * 1,000,000 = 10,000 — already a whole thousand.
        $this->assertSame('10000.00', MoneyFactory::toDecimalString($result->value));
    }

    public function test_ica_tax_calculator_applies_minimum_wage_floor(): void
    {
        $activity = new EconomicActivity(['code' => '4711', 'rate' => 1]);
        $activityResult = (new ActivityDetailCalculator)->calculate(new ActivityInput(
            economicActivity: $activity,
            declaredIncome: $this->money('100000'),
            rate: 1.0,
        ));

        // (1/1000) * 100,000 = 100 — well under the floor.
        $result = (new IcaTaxCalculator)->calculate(
            [$activityResult],
            null,
            $this->money('50000'),
        );

        $this->assertTrue($result->minimumWageFloorApplied);
        $this->assertSame('50000.00', MoneyFactory::toDecimalString($result->industriaValue));
    }

    public function test_ica_tax_calculator_does_not_floor_when_above_minimum(): void
    {
        $activity = new EconomicActivity(['code' => '4711', 'rate' => 10]);
        $activityResult = (new ActivityDetailCalculator)->calculate(new ActivityInput(
            economicActivity: $activity,
            declaredIncome: $this->money('1000000'),
            rate: 10.0,
        ));

        $result = (new IcaTaxCalculator)->calculate(
            [$activityResult],
            null,
            $this->money('3000'),
        );

        $this->assertFalse($result->minimumWageFloorApplied);
        $this->assertSame('10000.00', MoneyFactory::toDecimalString($result->industriaValue));
    }

    public function test_billboard_and_fire_department_calculator_respects_enabled_toggles(): void
    {
        $billboard = new Concept(['type' => 'billboard', 'value' => 10]);
        $fireDepartment = new Concept(['type' => 'fire_department', 'value' => 20]);

        $enabled = (new BillboardAndFireDepartmentCalculator)->calculate(
            $this->money('10000'),
            $billboard,
            true,
            $fireDepartment,
            true,
        );

        $this->assertSame('1000.00', MoneyFactory::toDecimalString($enabled->billboardValue));
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($enabled->fireDepartmentValue));

        $disabled = (new BillboardAndFireDepartmentCalculator)->calculate(
            $this->money('10000'),
            $billboard,
            false,
            $fireDepartment,
            false,
        );

        $this->assertSame('0.00', MoneyFactory::toDecimalString($disabled->billboardValue));
        $this->assertSame('0.00', MoneyFactory::toDecimalString($disabled->fireDepartmentValue));
    }

    public function test_discount_and_interest_calculator_only_applies_to_enabled_components(): void
    {
        $result = (new DiscountAndInterestCalculator)->calculate(
            industriaValue: $this->money('10000'),
            billboardValue: $this->money('1000'),
            fireDepartmentValue: $this->money('200'),
            discount: new RateApplicability(industria: true, billboard: true, fireDepartment: false, percentage: 5.0),
            interest: new RateApplicability(industria: true, billboard: false, fireDepartment: false, percentage: 1.0),
        );

        // 10,000*5% + 1,000*5% = 500 + 50
        $this->assertSame('550.00', MoneyFactory::toDecimalString($result->totalDiscount));
        // 10,000*1%
        $this->assertSame('100.00', MoneyFactory::toDecimalString($result->totalInterest));
    }

    public function test_discount_and_interest_calculator_returns_zero_when_percentage_is_null_or_zero(): void
    {
        $result = (new DiscountAndInterestCalculator)->calculate(
            industriaValue: $this->money('10000'),
            billboardValue: $this->money('1000'),
            fireDepartmentValue: $this->money('200'),
            discount: new RateApplicability(industria: true, billboard: true, fireDepartment: true, percentage: null),
            interest: new RateApplicability(industria: true, billboard: true, fireDepartment: true, percentage: 0.0),
        );

        $this->assertSame('0.00', MoneyFactory::toDecimalString($result->totalDiscount));
        $this->assertSame('0.00', MoneyFactory::toDecimalString($result->totalInterest));
    }

    public function test_legacy_rounding_to_nearest_thousand_half_up_does_not_ceil_first(): void
    {
        // teso-industria.php:1102 rounds total_payable (id38) with plain
        // round(x, -3, PHP_ROUND_HALF_UP) — no ceil-to-whole-unit step first,
        // unlike toNearestThousand() (used for industria/avisos/bomberil).
        // 1499.99 must round down to 1000, not up to 2000.
        $this->assertSame('1000.00', MoneyFactory::toDecimalString(
            LegacyRounding::toNearestThousandHalfUp($this->money('1499.99'))
        ));
        $this->assertSame('2000.00', MoneyFactory::toDecimalString(
            LegacyRounding::toNearestThousandHalfUp($this->money('1500.00'))
        ));
    }

    public function test_declaration_calculator_total_payable_rounds_half_up_without_ceiling_first(): void
    {
        // amountToPay lands at 10,499.01 (11,000 total tax due - 500.99
        // exemption) — one cent above 10,499. Legacy's plain half-up round
        // sends this to 10000 (it's closer to 10000 than to 11000), while the
        // old ceil-first rounding would first bump the cents up to a clean
        // 10,500.00 and then round that exact midpoint away from zero to
        // 11000.
        $result = $this->declarationCalculator()->calculate($this->baseContext([
            'discount' => new RateApplicability(industria: false, billboard: false, fireDepartment: false, percentage: null),
            'interest' => new RateApplicability(industria: false, billboard: false, fireDepartment: false, percentage: null),
            'exemptionValue' => $this->money('500.99'),
        ]));

        $this->assertSame('10000.00', MoneyFactory::toDecimalString($result->totalPayable));
    }

    private function baseContext(array $overrides = []): CalculationContext
    {
        $defaults = [
            'fiscalYear' => 2026,
            'taxpayerIdentificationNumber' => '900123456',
            'calculationMode' => DeclarationCalculationMode::AUTOMATIC,
            'taxableBase' => new TaxableBaseInput(
                grossIncome: $this->money('1000000'),
                incomeOutsideMunicipality: $this->money('0'),
                returnsRebatesDiscounts: $this->money('0'),
                exportIncome: $this->money('0'),
                fixedAssetSalesIncome: $this->money('0'),
                excludedIncome: $this->money('0'),
                exemptIncome: $this->money('0'),
            ),
            'activities' => [
                new ActivityInput(
                    new EconomicActivity(['code' => '4711', 'rate' => 10]),
                    $this->money('1000000'),
                    10.0,
                ),
            ],
            'minimumWageFloor' => $this->money('3000'),
            'billboardConcept' => new Concept(['type' => 'billboard', 'value' => 10]),
            'billboardEnabled' => true,
            'fireDepartmentConcept' => new Concept(['type' => 'fire_department', 'value' => 2]),
            'fireDepartmentEnabled' => false,
            'discount' => new RateApplicability(industria: true, billboard: true, fireDepartment: false, percentage: 5.0),
            'interest' => new RateApplicability(industria: true, billboard: false, fireDepartment: false, percentage: 1.0),
            'sanctions' => [],
            'additionalFinancialUnitsValue' => $this->money('0'),
            'securitySurchargeValue' => $this->money('0'),
            'exemptionValue' => $this->money('0'),
            'withholdingsValue' => $this->money('0'),
            'selfWithholdingsValue' => $this->money('0'),
            'priorYearAdvanceValue' => $this->money('0'),
            'nextYearAdvanceValue' => $this->money('0'),
            'priorFavorBalanceValue' => $this->money('0'),
            'voluntaryPaymentValue' => $this->money('0'),
            'manualValues' => null,
        ];

        return new CalculationContext(...array_merge($defaults, $overrides));
    }

    private function declarationCalculator(): DeclarationCalculator
    {
        return new DeclarationCalculator(
            new TaxableBaseCalculator,
            new ActivityDetailCalculator,
            new IcaTaxCalculator,
            new BillboardAndFireDepartmentCalculator,
            new DiscountAndInterestCalculator,
        );
    }

    public function test_declaration_calculator_rolls_up_the_full_automatic_liquidation(): void
    {
        $result = $this->declarationCalculator()->calculate($this->baseContext());

        $this->assertSame('10000.00', MoneyFactory::toDecimalString($result->industriaTaxValue));
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($result->billboardTaxValue));
        $this->assertSame('0.00', MoneyFactory::toDecimalString($result->fireDepartmentSurchargeValue));
        $this->assertSame('11000.00', MoneyFactory::toDecimalString($result->totalTaxDue));
        $this->assertSame('550.00', MoneyFactory::toDecimalString($result->promptPaymentDiscountValue));
        $this->assertSame('100.00', MoneyFactory::toDecimalString($result->latePaymentInterestValue));
        $this->assertSame('11000.00', MoneyFactory::toDecimalString($result->totalPayable));
        $this->assertSame('11000.00', MoneyFactory::toDecimalString($result->total));
        $this->assertFalse($result->minimumWageFloorApplied);
    }

    public function test_declaration_calculator_sums_sanctions_into_the_balance(): void
    {
        $sanction = new Sanction(['name' => 'Extemporaneidad', 'rate' => 5]);

        $result = $this->declarationCalculator()->calculate($this->baseContext([
            'sanctions' => [new SanctionInput($sanction, $this->money('2000'))],
        ]));

        $this->assertSame('2000.00', MoneyFactory::toDecimalString($result->sanctionsValue));
        // totalTaxDue 11,000 + sanctions 2,000 = 13,000 sumTotal/balance due.
        $this->assertSame('13000.00', MoneyFactory::toDecimalString($result->totalBalanceDue));
    }

    public function test_declaration_calculator_produces_a_favor_balance_when_sum_total_is_negative(): void
    {
        $result = $this->declarationCalculator()->calculate($this->baseContext([
            'exemptionValue' => $this->money('50000'),
        ]));

        // totalTaxDue 11,000 - exemption 50,000 = -39,000.
        $this->assertSame('0.00', MoneyFactory::toDecimalString($result->totalBalanceDue));
        $this->assertSame('39000.00', MoneyFactory::toDecimalString($result->totalFavorBalance));
        $this->assertSame('0.00', MoneyFactory::toDecimalString($result->amountToPay));
    }

    public function test_declaration_calculator_manual_mode_passes_through_entered_values_and_skips_derivation(): void
    {
        $result = $this->declarationCalculator()->calculate($this->baseContext([
            'calculationMode' => DeclarationCalculationMode::MANUAL,
            'taxableBase' => null,
            'activities' => [],
            'manualValues' => new ManualDeclarationValues(
                industriaValue: $this->money('20000'),
                billboardValue: $this->money('2000'),
                fireDepartmentValue: $this->money('0'),
                sanctionsValue: $this->money('0'),
                interestValue: $this->money('0'),
            ),
        ]));

        $this->assertSame('20000.00', MoneyFactory::toDecimalString($result->industriaTaxValue));
        $this->assertSame('2000.00', MoneyFactory::toDecimalString($result->billboardTaxValue));
        // Discount/interest still apply on manual-mode values — legacy gates
        // id36p/id37p on the entered percentage, not on tpcalculo.
        $this->assertSame('1100.00', MoneyFactory::toDecimalString($result->promptPaymentDiscountValue));
        $this->assertFalse($result->minimumWageFloorApplied);
        $this->assertNull($result->taxableBaseResult);
        $this->assertSame([], $result->activityResults);
    }

    public function test_calculation_service_persists_declaration_with_taxable_base_activity_details_and_sanctions(): void
    {
        $activity = EconomicActivity::create(['code' => '4711', 'name' => 'Comercio', 'rate' => 10, 'version' => 1]);
        $sanctionCatalog = Sanction::create(['name' => 'Extemporaneidad', 'rate' => 5]);
        $billboard = Concept::create(['type' => 'billboard', 'value' => 10, 'applies_from_year' => 2026]);

        $context = $this->baseContext([
            'activities' => [new ActivityInput($activity, $this->money('1000000'), 10.0)],
            'billboardConcept' => $billboard,
            'sanctions' => [new SanctionInput($sanctionCatalog, $this->money('500'))],
        ]);

        $service = new ICATaxCalculationService($this->declarationCalculator());

        $preview = $service->calculate($context);
        $this->assertFalse($preview->exists);

        $persisted = $service->calculateAndPersist($context);
        $this->assertTrue($persisted->exists);

        $fresh = $persisted->fresh(['taxableBase', 'activityDetails.economicActivity', 'sanctions.sanction']);
        $this->assertNotNull($fresh->taxableBase);
        $this->assertSame('1000000.00', MoneyFactory::toDecimalString($fresh->taxableBase->gross_income));
        $this->assertCount(1, $fresh->activityDetails);
        $this->assertSame('4711', $fresh->activityDetails->first()->economicActivity->code);
        $this->assertCount(1, $fresh->sanctions);
        $this->assertSame('Extemporaneidad', $fresh->sanctions->first()->sanction->name);
        $this->assertSame('500.00', MoneyFactory::toDecimalString($fresh->sanctions->first()->value));
    }
}
