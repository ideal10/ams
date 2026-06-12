<?php

namespace App\Private\Callables\Treasury\PropertyTax;

use App\Private\Models\Treasury\CurrencyUnitRange;
use App\Private\Models\Treasury\PropertyRecord;

class RateFilterCallables
{
    public static function stratumMatches(array $values, PropertyRecord $record): bool
    {
        return \in_array($record->stratum, $values);
    }

    public static function propertyTypeMatches(array $values, PropertyRecord $record): bool
    {
        return \in_array($record->property_type_id, $values);
    }

    public static function economicDestinationMatches(array $values, PropertyRecord $record): bool
    {
        return \in_array($record->economic_destination_id, $values);
    }

    public static function economicDestinationCodeMatches(array $values, PropertyRecord $record): bool
    {
        return \in_array($record->economic_destination_code, $values);
    }

    public static function appraisalInCurrencyUnitRange(array $values, PropertyRecord $record): bool
    {
        foreach ($values as $id) {
            /** @var ?CurrencyUnitRange $currency_unit_range */
            $currency_unit_range = CurrencyUnitRange::find($id);

            if ($currency_unit_range === null) {
                continue;
            }

            return $currency_unit_range->isInRange($record->appraisal_value);
        }

        return false;
    }
}
