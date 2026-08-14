<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\ConceptFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\ConceptRateFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\StatuteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class ConceptRateControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_store_adds_a_second_rate_to_an_existing_concept(): void
    {
        $concept = ConceptFactory::new()->for(StatuteFactory::new()->create(), 'statute')->create();
        $this->assertSame(1, $concept->rates()->count());

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.concepts.rates.store', $concept), [
                'value' => 12,
                'divisor' => 1000,
                'applies_from_year' => 2030,
                'applies_from_month' => 1,
            ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame(2, $concept->rates()->count());
        $this->assertDatabaseHas('property_tax_concept_rates', [
            'concept_id' => $concept->id,
            'applies_from_year' => 2030,
        ]);
    }

    public function test_update_edits_a_specific_rate_by_id(): void
    {
        $concept = ConceptFactory::new()->for(StatuteFactory::new()->create(), 'statute')->create();
        $firstRate = $concept->rates()->first();
        $secondRate = ConceptRateFactory::new()->for($concept)->create(['value' => 5, 'applies_from_year' => 2031]);

        $response = $this->actingAs($this->user, 'private')
            ->put(route('private.treasury.property_tax_settings.rates.update', $secondRate), [
                'value' => 99,
                'divisor' => 1000,
                'applies_from_year' => 2031,
                'applies_from_month' => 1,
            ]);

        $response->assertSessionHasNoErrors();

        $this->assertSame('99.00', ConceptRate::find($secondRate->id)->value);
        $this->assertNotEquals('99.00', ConceptRate::find($firstRate->id)->value);
    }

    public function test_destroy_removes_one_rate_without_touching_the_others(): void
    {
        $concept = ConceptFactory::new()->for(StatuteFactory::new()->create(), 'statute')->create();
        $firstRate = $concept->rates()->first();
        $secondRate = ConceptRateFactory::new()->for($concept)->create(['applies_from_year' => 2031]);

        $response = $this->actingAs($this->user, 'private')
            ->delete(route('private.treasury.property_tax_settings.rates.destroy', $secondRate));

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('property_tax_concept_rates', ['id' => $secondRate->id]);
        $this->assertDatabaseHas('property_tax_concept_rates', ['id' => $firstRate->id]);
    }
}
