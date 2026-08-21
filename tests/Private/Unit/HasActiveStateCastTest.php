<?php

namespace Tests\Private\Unit;

use App\Private\Models\Treasury\ICATax\Sanction;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class HasActiveStateCastTest extends TenantTestCase
{
    use RefreshDatabase;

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
        $sanction = Sanction::create(['name' => 'Extemporaneidad', 'rate' => 5, 'is_active' => true]);

        $fresh = Sanction::find($sanction->id);

        $this->assertIsBool($fresh->is_active);
        $this->assertTrue($fresh->is_active);
    }

    /**
     * Same fix, but on a model that already overrides casts() for other
     * attributes (min_value) — mergeCasts() must still apply on top of it.
     */
    public function test_is_active_is_cast_to_a_native_boolean_on_a_model_with_its_own_casts(): void
    {
        $statute = Statute::create(['name' => 'Estatuto Tributario', 'applies_from_year' => 2026]);
        $concept = Concept::create(['type' => 'property', 'min_value' => 0, 'statute_id' => $statute->id]);

        $fresh = Concept::find($concept->id);

        $this->assertIsBool($fresh->is_active);
        $this->assertTrue($fresh->is_active);
    }
}
