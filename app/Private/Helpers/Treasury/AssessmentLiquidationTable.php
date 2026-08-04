<?php

namespace App\Private\Helpers\Treasury;

use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Support\Money\MoneyFactory;
use Money\Money;

/**
 * Column flags and totals for the v0.1-style liquidation tables rendered by
 * the treasury PDF documents (factura_predial / estado_cuenta layouts).
 *
 * Row values are read straight from the Assessment / AssessmentDetail
 * accessors by the Blade templates; this class only holds the cross-row
 * aggregations. Keys are kept in Spanish because they name the printed
 * v0.1 column headers, not domain concepts.
 */
class AssessmentLiquidationTable
{
    /**
     * Which optional columns must be rendered for the given assessments
     * (v0.1 called these "estatutoFlags").
     *
     * @param  iterable<Assessment>  $assessments
     * @return array{bomberil: bool, ambiental: bool, alumbrado: bool, descuento_interes: bool, descuento_incentivo: bool}
     */
    public static function flags(iterable $assessments): array
    {
        $flags = [
            'bomberil' => false,
            'ambiental' => false,
            'alumbrado' => false,
            'descuento_interes' => false,
            'descuento_incentivo' => false,
        ];

        foreach ($assessments as $assessment) {
            $flags['bomberil'] = $flags['bomberil'] || $assessment->fire_department_detail !== null;
            $flags['ambiental'] = $flags['ambiental'] || $assessment->environmental_detail !== null;
            $flags['alumbrado'] = $flags['alumbrado'] || $assessment->street_lighting_detail !== null;

            // v0.1 triggered these columns on the predial discounts only.
            $flags['descuento_interes'] = $flags['descuento_interes']
                || ($assessment->property_detail?->interest_discount?->isPositive() ?? false);
            $flags['descuento_incentivo'] = $flags['descuento_incentivo']
                || ($assessment->property_detail?->incentive_discount?->isPositive() ?? false);
        }

        return $flags;
    }

    /**
     * Column totals across all assessments, keyed by the printed column.
     *
     * @param  iterable<Assessment>  $assessments
     * @return array{predial: Money, predial_descuento: Money, predial_intereses: Money, predial_descuento_intereses: Money, bomberil: Money, bomberil_intereses: Money, bomberil_descuento_intereses: Money, ambiental: Money, ambiental_intereses: Money, ambiental_descuento_intereses: Money, alumbrado: Money, sobretasas_intereses: Money, total: Money}
     */
    public static function totals(iterable $assessments): array
    {
        $totals = [
            'predial' => MoneyFactory::zero(),
            'predial_descuento' => MoneyFactory::zero(),
            'predial_intereses' => MoneyFactory::zero(),
            'predial_descuento_intereses' => MoneyFactory::zero(),
            'bomberil' => MoneyFactory::zero(),
            'bomberil_intereses' => MoneyFactory::zero(),
            'bomberil_descuento_intereses' => MoneyFactory::zero(),
            'ambiental' => MoneyFactory::zero(),
            'ambiental_intereses' => MoneyFactory::zero(),
            'ambiental_descuento_intereses' => MoneyFactory::zero(),
            'alumbrado' => MoneyFactory::zero(),
            'sobretasas_intereses' => MoneyFactory::zero(),
            'total' => MoneyFactory::zero(),
        ];

        foreach ($assessments as $assessment) {
            $property = $assessment->property_detail;
            $fire = $assessment->fire_department_detail;
            $environmental = $assessment->environmental_detail;
            $lighting = $assessment->street_lighting_detail;

            $totals['predial'] = $totals['predial']->add($property?->net_amount ?? MoneyFactory::zero());
            $totals['predial_descuento'] = $totals['predial_descuento']->add($property?->incentive_discount ?? MoneyFactory::zero());
            $totals['predial_intereses'] = $totals['predial_intereses']->add($property?->interest ?? MoneyFactory::zero());
            $totals['predial_descuento_intereses'] = $totals['predial_descuento_intereses']->add($property?->interest_discount ?? MoneyFactory::zero());
            $totals['bomberil'] = $totals['bomberil']->add($fire?->net_amount ?? MoneyFactory::zero());
            $totals['bomberil_intereses'] = $totals['bomberil_intereses']->add($fire?->interest ?? MoneyFactory::zero());
            $totals['bomberil_descuento_intereses'] = $totals['bomberil_descuento_intereses']->add($fire?->interest_discount ?? MoneyFactory::zero());
            $totals['ambiental'] = $totals['ambiental']->add($environmental?->net_amount ?? MoneyFactory::zero());
            $totals['ambiental_intereses'] = $totals['ambiental_intereses']->add($environmental?->interest ?? MoneyFactory::zero());
            $totals['ambiental_descuento_intereses'] = $totals['ambiental_descuento_intereses']->add($environmental?->interest_discount ?? MoneyFactory::zero());
            $totals['alumbrado'] = $totals['alumbrado']->add($lighting?->net_amount ?? MoneyFactory::zero());
            $totals['sobretasas_intereses'] = $totals['sobretasas_intereses']->add($assessment->surcharge_interest);
            $totals['total'] = $totals['total']->add($assessment->total);
        }

        return $totals;
    }
}
