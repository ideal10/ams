<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\ConceptCapFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\ConceptFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\ConceptRateFilterFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class ConceptControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_store_rejects_zero_divisor(): void
    {
        $statute = StatuteFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.concepts.store'), [
                'type' => 'property',
                'value' => 10,
                'divisor' => 0,
                'applies_from_year' => 2026,
                'applies_from_month' => 1,
                'statute_id' => $statute->id,
            ]);

        $response->assertSessionHasErrors('divisor');
        $this->assertDatabaseMissing('property_tax_concepts', ['statute_id' => $statute->id]);
    }

    public function test_store_accepts_nonzero_divisor(): void
    {
        $statute = StatuteFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.concepts.store'), [
                'type' => 'property',
                'value' => 10,
                'divisor' => 1000,
                'applies_from_year' => 2026,
                'applies_from_month' => 1,
                'statute_id' => $statute->id,
            ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('property_tax_concepts', ['statute_id' => $statute->id]);
        $this->assertDatabaseHas('property_tax_concept_rates', ['divisor' => 1000]);
    }

    public function test_store_syncs_filters_and_caps_without_mass_assigning_them_to_the_concept(): void
    {
        $statute = StatuteFactory::new()->create();
        $filter = ConceptRateFilterFactory::new()->create();
        $cap = ConceptCapFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.concepts.store'), [
                'type' => 'property',
                'value' => 10,
                'divisor' => 1000,
                'applies_from_year' => 2026,
                'applies_from_month' => 1,
                'statute_id' => $statute->id,
                'filter_ids' => [$filter->id],
                'cap_ids' => [$cap->id],
            ]);

        $response->assertSessionHasNoErrors();
        $concept = Concept::where('statute_id', $statute->id)->firstOrFail();
        $this->assertSame([$cap->id], $concept->caps()->pluck('property_tax_concept_caps.id')->all());
        $this->assertSame([$filter->id], $concept->rates()->firstOrFail()->filters()->pluck('property_tax_concept_rate_filters.id')->all());
    }

    public function test_update_does_not_mutate_concept_rates(): void
    {
        $concept = ConceptFactory::new()->for(StatuteFactory::new()->create(), 'statute')->create();
        $rate = $concept->rates()->first();
        $originalValue = $rate->value;

        $response = $this->actingAs($this->user, 'private')
            ->put(route('private.treasury.property_tax_settings.concepts.update', $concept), [
                'type' => $concept->type,
                'statute_id' => $concept->statute_id,
                'has_incentive_discount' => false,
                'has_interest' => true,
                'has_interest_discount' => false,
            ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame(1, $concept->rates()->count(), 'update() must not create or remove rates');
        $this->assertEquals($originalValue, ConceptRate::find($rate->id)->value);
    }

    public function test_destroy_deletes_concept(): void
    {
        $concept = ConceptFactory::new()->for(StatuteFactory::new()->create(), 'statute')->create();

        $response = $this->actingAs($this->user, 'private')
            ->delete(route('private.treasury.property_tax_settings.concepts.destroy', $concept));

        $response->assertRedirect(route('private.treasury.property_tax_settings.concepts.index'));
        $this->assertDatabaseMissing('property_tax_concepts', ['id' => $concept->id]);
    }
}
