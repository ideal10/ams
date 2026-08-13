<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use Database\Factories\Private\Models\PrivateUserFactory;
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
}
