<?php

namespace App\Private\Calculators\Treasury\ICATax;

use App\Private\Support\Money\MoneyFactory;

/**
 * Mirrors teso-industria.php's "Actividades Gravadas" tab:
 * `dvalores[] = round(ceil((tarifa / 1000) * ingreso) / 1000, 0) * 1000`.
 */
class ActivityDetailCalculator
{
    public function calculate(ActivityInput $activity): ActivityCalculationResult
    {
        $income = (float) MoneyFactory::toDecimalString($activity->declaredIncome);
        $rawValue = ($activity->rate / 1000) * $income;

        $value = LegacyRounding::toNearestThousand(MoneyFactory::fromDecimalString((string) $rawValue));

        return new ActivityCalculationResult(
            input: $activity,
            value: $value,
        );
    }
}
