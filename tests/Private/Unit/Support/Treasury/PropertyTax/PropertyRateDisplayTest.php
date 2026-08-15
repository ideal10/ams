<?php

namespace Tests\Private\Unit\Support\Treasury\PropertyTax;

use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use App\Private\Support\Treasury\PropertyTax\PropertyRateDisplay;
use Tests\TestCase;

class PropertyRateDisplayTest extends TestCase
{
    public function test_formats_rate_from_concept_rate_with_one_decimal_place(): void
    {
        $detail = new AssessmentDetail(['type' => 'property']);
        $detail->setRelation('conceptRate', new ConceptRate(['value' => 10.00, 'divisor' => 1000]));

        $this->assertSame('10.0 x mil', PropertyRateDisplay::forDetail($detail, null));
    }

    /**
     * Regression: when the calculation falls back to the record's cached
     * rate_per_mille (no ConceptRate covers the fiscal year), the transient,
     * unsaved ConceptRate used at calculation time leaves concept_rate_id null
     * once persisted — the rate must still display, recovered from the record.
     */
    public function test_falls_back_to_record_rate_per_mille_when_concept_rate_is_missing(): void
    {
        $detail = new AssessmentDetail(['type' => 'property', 'concept_rate_id' => null]);
        $record = new PropertyRecord(['rate_per_mille' => 10.0]);

        $this->assertSame('10.0 x mil', PropertyRateDisplay::forDetail($detail, $record));
    }

    public function test_does_not_fall_back_for_non_property_detail_types(): void
    {
        $detail = new AssessmentDetail(['type' => 'fire_department', 'concept_rate_id' => null]);
        $record = new PropertyRecord(['rate_per_mille' => 10.0]);

        $this->assertNull(PropertyRateDisplay::forDetail($detail, $record));
    }

    public function test_returns_null_when_no_rate_is_available_at_all(): void
    {
        $detail = new AssessmentDetail(['type' => 'property', 'concept_rate_id' => null]);

        $this->assertNull(PropertyRateDisplay::forDetail($detail, null));
    }

    public function test_returns_null_for_null_detail(): void
    {
        $this->assertNull(PropertyRateDisplay::forDetail(null, null));
    }
}
