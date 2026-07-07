<?php

namespace App\Private\Helpers\Treasury;

use App\Private\Models\Treasury\PropertyTax\Assessment;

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
                || ($assessment->property_detail?->interest_discount ?? 0) > 0;
            $flags['descuento_incentivo'] = $flags['descuento_incentivo']
                || ($assessment->property_detail?->incentive_discount ?? 0) > 0;
        }

        return $flags;
    }

    /**
     * Column totals across all assessments, keyed by the printed column.
     *
     * @param  iterable<Assessment>  $assessments
     * @return array{predial: float, predial_descuento: float, predial_intereses: float, predial_descuento_intereses: float, bomberil: float, bomberil_intereses: float, bomberil_descuento_intereses: float, ambiental: float, ambiental_intereses: float, ambiental_descuento_intereses: float, alumbrado: float, sobretasas_intereses: float, total: float}
     */
    public static function totals(iterable $assessments): array
    {
        $totals = [
            'predial' => 0.0,
            'predial_descuento' => 0.0,
            'predial_intereses' => 0.0,
            'predial_descuento_intereses' => 0.0,
            'bomberil' => 0.0,
            'bomberil_intereses' => 0.0,
            'bomberil_descuento_intereses' => 0.0,
            'ambiental' => 0.0,
            'ambiental_intereses' => 0.0,
            'ambiental_descuento_intereses' => 0.0,
            'alumbrado' => 0.0,
            'sobretasas_intereses' => 0.0,
            'total' => 0.0,
        ];

        foreach ($assessments as $assessment) {
            $property = $assessment->property_detail;
            $fire = $assessment->fire_department_detail;
            $environmental = $assessment->environmental_detail;
            $lighting = $assessment->street_lighting_detail;

            $totals['predial'] += $property?->net_amount ?? 0;
            $totals['predial_descuento'] += (float) ($property?->incentive_discount ?? 0);
            $totals['predial_intereses'] += (float) ($property?->interest ?? 0);
            $totals['predial_descuento_intereses'] += (float) ($property?->interest_discount ?? 0);
            $totals['bomberil'] += $fire?->net_amount ?? 0;
            $totals['bomberil_intereses'] += (float) ($fire?->interest ?? 0);
            $totals['bomberil_descuento_intereses'] += (float) ($fire?->interest_discount ?? 0);
            $totals['ambiental'] += $environmental?->net_amount ?? 0;
            $totals['ambiental_intereses'] += (float) ($environmental?->interest ?? 0);
            $totals['ambiental_descuento_intereses'] += (float) ($environmental?->interest_discount ?? 0);
            $totals['alumbrado'] += $lighting?->net_amount ?? 0;
            $totals['sobretasas_intereses'] += $assessment->surcharge_interest;
            $totals['total'] += (float) $assessment->total;
        }

        return $totals;
    }
}
