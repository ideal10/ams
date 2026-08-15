<?php

namespace App\Private\Support\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;

class PropertyRateDisplay
{
    /**
     * Format an assessment detail's rate for display (e.g. "10.0 x mil").
     *
     * PropertyTaxCalculationContextResolver::resolve() falls back to the record's
     * cached rate_per_mille (always per-mille, i.e. divisor 1000) when no ConceptRate
     * covers the fiscal year, building a transient, unsaved ConceptRate for the
     * calculation. Associating an unsaved model leaves concept_rate_id null on the
     * persisted AssessmentDetail, so the rate must be recovered from the record here
     * instead of via the (absent) conceptRate relation.
     */
    public static function forDetail(?AssessmentDetail $detail, ?PropertyRecord $record): ?string
    {
        if ($detail?->conceptRate !== null) {
            return number_format((float) $detail->conceptRate->value, 1).' '.$detail->conceptRate->divisor_label;
        }

        if ($detail?->type === 'property' && $record?->rate_per_mille !== null) {
            return number_format($record->rate_per_mille, 1).' '.DivisorLabeler::label(1000.0);
        }

        return null;
    }
}
