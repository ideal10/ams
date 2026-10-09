<?php

namespace App\Private\Callables\Treasury\PropertyTax;

use App\Private\Models\Treasury\FiscalUnitRange;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Support\Money\MoneyFactory;

class ConceptRateFilterCallables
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

    public static function appraisalInFiscalUnitRange(array $values, PropertyRecord $record): bool
    {
        foreach ($values as $id) {
            /** @var ?FiscalUnitRange $fiscalUnitRange */
            $fiscalUnitRange = FiscalUnitRange::find($id);

            $appraisalValue = (float) MoneyFactory::toDecimalString($record->appraisal_value);

            if ($fiscalUnitRange !== null && $fiscalUnitRange->isInRange($appraisalValue, (int) $record->fiscal_year)) {
                return true;
            }
        }

        return false;
    }
}
