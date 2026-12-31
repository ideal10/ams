<?php

namespace App\Office\Helpers\Treasury;

use App\Office\Models\Treasury\PropertyTax\Assessment;

/**
 * Column flags and totals for the v0.1-style liquidation tables rendered by
 * the treasury PDF documents (factura_predial / estado_cuenta layouts).
 *
 * Which columns there are comes from the assessments, and the figures from the
 * document's own whole-peso amounts. Keys are kept in Spanish because they
 * name the printed v0.1 column headers, not domain concepts.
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
     * What each row of the table shows, in whole pesos and keyed by the
     * printed column, from the document's own amounts. The administrative
     * charge is printed apart, so it is in none of them.
     *
     * @param  list<array<string, int|string|null>>  $yearAmounts  a document's `printedYearAmounts()`
     * @return array<int, array<string, int>> by fiscal year
     */
    public static function rows(array $yearAmounts): array
    {
        $rows = [];

        foreach ($yearAmounts as $year) {
            $rows[(int) $year['fiscal_year']] = [
                'avaluo' => (int) $year['appraisal'],
                'predial_bruto' => (int) $year['gross_property'],
                'predial_descuento' => (int) $year['incentive_discount'],
                'predial' => (int) $year['property'],
                'predial_intereses' => (int) $year['property_interest'],
                'predial_descuento_intereses' => (int) $year['property_interest_discount'],
                'bomberil' => (int) $year['fire_department'],
                'ambiental' => (int) $year['environmental'],
                'alumbrado' => (int) $year['street_lighting'],
                'sobretasas_intereses' => (int) $year['fire_department_interest'] + (int) $year['environmental_interest'],
                'total_incentive_discount' => (int) $year['incentive_discount'],
                'total_interest_discount' => (int) $year['property_interest_discount'] + (int) $year['fire_department_interest_discount'] + (int) $year['environmental_interest_discount'],
                'total' => (int) $year['total'] - (int) $year['administrative_charge'],
            ];
        }

        return $rows;
    }

    /**
     * The sum of each column.
     *
     * @param  array<int, array<string, int>>  $rows  from `rows()`
     * @return array<string, int>
     */
    public static function totals(array $rows): array
    {
        return self::sum($rows, ['predial_bruto', 'predial_descuento', 'predial', 'predial_intereses', 'predial_descuento_intereses', 'bomberil', 'ambiental', 'alumbrado', 'sobretasas_intereses', 'total']);
    }

    /**
     * The persuasive invoice's columns, which have none for the discounts:
     * they are inside the property tax, before discount, and the surcharges
     * are one column with their interest.
     *
     * @param  list<array<string, int|string|null>>  $yearAmounts
     * @return array<int, array{predial: int, interest: int, sobretasa: int, descuento: int, total: int}> by fiscal year
     */
    public static function persuasiveRows(array $yearAmounts): array
    {
        $rows = [];

        foreach ($yearAmounts as $year) {
            $interestDiscounts = (int) $year['property_interest_discount'] + (int) $year['fire_department_interest_discount'] + (int) $year['environmental_interest_discount'];

            $rows[(int) $year['fiscal_year']] = [
                'predial' => (int) $year['gross_property'] + $interestDiscounts,
                'interest' => (int) $year['property_interest'],
                'sobretasa' => (int) $year['fire_department'] + (int) $year['fire_department_interest'] + (int) $year['environmental'] + (int) $year['environmental_interest'],
                'descuento' => (int) $year['incentive_discount'] + $interestDiscounts,
                'total' => (int) $year['total'] - (int) $year['administrative_charge'],
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, int|string|null>>  $yearAmounts
     * @return array{predial: int, interest: int, sobretasa: int, descuento: int, total: int}
     */
    public static function persuasiveTotals(array $yearAmounts): array
    {
        return self::sum(self::persuasiveRows($yearAmounts), ['predial', 'interest', 'sobretasa', 'descuento', 'total']);
    }

    /**
     * Each year's concepts added up: tax and surcharges before discount, their
     * interest and the discounts. What settlements, the outstanding years and
     * the spreadsheets list.
     *
     * @param  list<array<string, int|string|null>>  $yearAmounts
     * @return array<int, array{total_value: int, total_interest: int, total_incentive_discount: int, total_interest_discount: int, total: int}> by fiscal year
     */
    public static function summaryRows(array $yearAmounts): array
    {
        $rows = [];

        foreach ($yearAmounts as $year) {
            $rows[(int) $year['fiscal_year']] = [
                'total_value' => (int) $year['gross_property'] + (int) $year['fire_department'] + (int) $year['environmental'] + (int) $year['street_lighting'],
                'total_interest' => (int) $year['property_interest'] + (int) $year['fire_department_interest'] + (int) $year['environmental_interest'],
                'total_incentive_discount' => (int) $year['incentive_discount'],
                'total_interest_discount' => (int) $year['property_interest_discount'] + (int) $year['fire_department_interest_discount'] + (int) $year['environmental_interest_discount'],
                'total' => (int) $year['total'] - (int) $year['administrative_charge'],
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, int>>  $rows
     * @param  list<string>  $columns
     * @return array<string, int>
     */
    private static function sum(array $rows, array $columns): array
    {
        return array_combine($columns, array_map(fn (string $column): int => array_sum(array_column($rows, $column)), $columns));
    }
}
