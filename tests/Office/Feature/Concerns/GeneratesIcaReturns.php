<?php

namespace Tests\Office\Feature\Concerns;

use App\Office\Calculators\Treasury\IcaTax\ActivityInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\TaxpayerProfile;
use App\Office\Enums\Parties\PersonType;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\TaxpayerRegime;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Money\Money;

/**
 * Made-up annual returns with everything that makes their lines hard to add
 * up: credits about as large as the tax, or larger, so that it ends in cents
 * owed or in favor; sanctions, interest and discounts typed by staff, a
 * discount above what is owed, and voluntary payments. The seed is the one of
 * `GeneratesAssessments`.
 */
trait GeneratesIcaReturns
{
    use GeneratesAssessments;

    /**
     * @param  bool  $isBookable  leaves out the lines Financiero has no concept for (26, 28 and 32)
     */
    protected function randomIcaReturn(bool $isBookable = false): DeclarationInput
    {
        $random = $this->randomizer();
        $chance = fn (int $oneIn): bool => $random->getInt(1, $oneIn) === 1;
        $money = fn (int $maximum): Money => MoneyFactory::fromDecimalString($this->decimal($this->randomCents($maximum)));
        $typed = fn (int $maximum): array => ['amount' => $money($maximum), 'reason' => 'Prueba'];

        $isManual = $chance(3);
        $income = $random->getInt(0, 400_000_000);
        $amounts = [FormLine::GROSS_INCOME->value => MoneyFactory::fromDecimalString((string) $income)];
        $manual = [];
        $overrides = [];

        if ($isManual) {
            foreach ([FormLine::ICA_TAX, FormLine::SIGNS_AND_BILLBOARDS, FormLine::FIRE_DEPARTMENT] as $line) {
                $manual[$line->value] = $money(300_000_000);
            }
        }

        foreach ([FormLine::WITHHOLDINGS, FormLine::PRIOR_ADVANCE, ...($isBookable ? [] : [FormLine::EXEMPTION, FormLine::SELF_WITHHOLDINGS, FormLine::PRIOR_FAVOR_BALANCE])] as $line) {
            if ($chance(2)) {
                $amounts[$line->value] = $money(200_000_000);
            }
        }

        foreach ([[FormLine::NEXT_ADVANCE, 3, 100_000_000], [FormLine::VOLUNTARY_PAYMENT, 4, 20_000_000]] as [$line, $oneIn, $maximum]) {
            if ($chance($oneIn)) {
                $amounts[$line->value] = $money($maximum);
            }
        }

        foreach ([[FormLine::SANCTIONS, 3, 60_000_000], [FormLine::INTEREST, 4, 30_000_000], [FormLine::DISCOUNT, 5, 60_000_000]] as [$line, $oneIn, $maximum]) {
            if ($chance($oneIn)) {
                $overrides[$line->value] = $typed($maximum);
            }
        }

        return new DeclarationInput(
            $isManual ? CalculationMode::MANUAL : CalculationMode::AUTOMATIC,
            new TaxpayerProfile(regime: TaxpayerRegime::ORDINARY->value, personType: PersonType::Legal->value, establishments: 1, hasSigns: $chance(2), identificationNumber: '900123456'),
            CarbonImmutable::parse('2025-03-01'),
            amounts: $amounts,
            activities: [new ActivityInput('4711', 'COMERCIO AL POR MENOR', '7', MoneyFactory::fromDecimalString((string) $income), $this->activity->id)],
            manualAmounts: $manual,
            overrides: $overrides,
            discountPercentage: $chance(3) ? (string) $random->getInt(1, 100) : null,
            interestPercentage: $chance(2) ? (string) $random->getInt(1, 60) : null,
        );
    }
}
