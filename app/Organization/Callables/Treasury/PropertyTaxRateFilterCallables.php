<?php

namespace App\Organization\Callables\Treasury;

use App\Organization\Models\Treasury\CurrencyUnitRange;
use App\Organization\Models\Treasury\PropertyRecord;

class PropertyTaxRateFilterCallables
{
    public static function stratumMatches(array $values, PropertyRecord $record): bool
    {
        return in_array($record->stratum, $values);
    }

    public static function propertyTypeMatches(array $values, PropertyRecord $record): bool
    {
        return in_array($record->property_type_id, $values);
    }

    public static function economicDestinationMatches(array $values, PropertyRecord $record): bool
    {
        return in_array($record->economic_destination_code?->economic_destination_id, $values);
    }

    public static function economicDestinationCodeMatches(array $values, PropertyRecord $record): bool
    {
        return in_array($record->economic_destination_code_id, $values);
    }

    public static function appraisalInCurrencyUnitRange(array $values, PropertyRecord $record): bool
    {
        /** @var int|null */
        $currency_unit_range_id = $values[0] ?? null;

        /** @var CurrencyUnitRange|null */
        $currency_unit_range = CurrencyUnitRange::find($currency_unit_range_id);

        if (!$currency_unit_range) {
            return false;
        }

        /** @var float */
        $currency_unit_value =
            $currency_unit_range->currency_unit?->latest_value?->value ?? 1.0;

        /** @var float */
        $appraisal_in_currency_unit = $record->appraisal_value / $currency_unit_value;

        return ($currency_unit_range->from_value === null || $appraisal_in_currency_unit >= $currency_unit_range->from_value) &&
                ($currency_unit_range->to_value === null || $appraisal_in_currency_unit <= $currency_unit_range->to_value);
    }
}
