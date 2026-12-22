<?php

namespace Tests\Office\Unit;

use App\Office\Models\Treasury\FiscalUnit;
use App\Office\Models\Treasury\PropertyTax\Statute;
use Database\Factories\Office\Models\Treasury\PropertyTax\ConceptFactory;
use Tests\TenantTestCase;

class HasActiveStateCastTest extends TenantTestCase
{
    /**
     * `is_active` is a plain `boolean()` migration column with no cast declared
     * on the model itself — without HasActiveState::initializeHasActiveState()
     * merging the cast in, MySQL returns it as an int/string, and the ActiveToggle
     * checkbox's `v-model` (which does a strict `looseEqual(value, true)` check)
     * renders it unchecked even for active records, which then makes the next
     * click toggle an already-active record off instead of on.
     */
    public function test_is_active_is_cast_to_a_native_boolean_on_a_model_without_its_own_casts(): void
    {
        $fiscalUnit = FiscalUnit::create(['name' => 'UVT', 'is_active' => true]);

        $fresh = FiscalUnit::find($fiscalUnit->id);

        $this->assertIsBool($fresh->is_active);
        $this->assertTrue($fresh->is_active);
    }

    /**
     * Same fix, but on a model that already overrides casts() for other
     * attributes — mergeCasts() must still apply on top of it.
     */
    public function test_is_active_is_cast_to_a_native_boolean_on_a_model_with_its_own_casts(): void
    {
        $statute = Statute::factory()->create();
        $concept = ConceptFactory::new()->create(['statute_id' => $statute->id, 'is_active' => true]);

        $fresh = $concept::find($concept->id);

        $this->assertIsBool($fresh->is_active);
        $this->assertTrue($fresh->is_active);
    }

    public function test_toggling_keeps_the_flag_a_native_boolean(): void
    {
        $fiscalUnit = FiscalUnit::create(['name' => 'UVT', 'is_active' => true]);

        $fiscalUnit->toggleActive();

        $this->assertFalse(FiscalUnit::find($fiscalUnit->id)->is_active);
    }
}
