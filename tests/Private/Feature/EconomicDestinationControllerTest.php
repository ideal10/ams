<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\EconomicDestinationFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class EconomicDestinationControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_index_renders_with_economic_destinations(): void
    {
        EconomicDestinationFactory::new()->create(['name' => 'Residencial']);
        EconomicDestinationFactory::new()->create(['name' => 'Comercial']);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.economic_destinations.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/economic-destinations/Index')
            ->has('economicDestinations.data', 2)
        );
    }

    public function test_create_renders(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.economic_destinations.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/economic-destinations/Create')
        );
    }

    public function test_store_creates_economic_destination(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.economic_destinations.store'), [
                'name' => 'Industrial',
            ]);

        $response->assertRedirect(route('private.treasury.property_tax_settings.economic_destinations.index'));
        $this->assertDatabaseHas('property_tax_economic_destinations', ['name' => 'Industrial']);
    }

    public function test_store_validates_name_required(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.economic_destinations.store'), []);

        $response->assertSessionHasErrors('name');
    }

    public function test_edit_renders_with_economic_destination(): void
    {
        $destination = EconomicDestinationFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.economic_destinations.edit', $destination));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/economic-destinations/Edit')
            ->has('economicDestination')
        );
    }

    public function test_update_persists_changes(): void
    {
        $destination = EconomicDestinationFactory::new()->create(['name' => 'Original']);

        $response = $this->actingAs($this->user, 'private')
            ->put(route('private.treasury.property_tax_settings.economic_destinations.update', $destination), [
                'name' => 'Updated',
            ]);

        $response->assertRedirect(route('private.treasury.property_tax_settings.economic_destinations.index'));
        $destination->refresh();
        $this->assertSame('Updated', $destination->name);
    }

    public function test_trashed_toggle_soft_deletes_then_restores(): void
    {
        $destination = EconomicDestinationFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.economic_destinations.trashed_toggle', $destination));

        $response->assertRedirect();
        $this->assertSoftDeleted('property_tax_economic_destinations', ['id' => $destination->id]);

        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.property_tax_settings.economic_destinations.trashed_toggle', $destination));

        $response->assertRedirect();
        $this->assertDatabaseHas('property_tax_economic_destinations', ['id' => $destination->id, 'deleted_at' => null]);
    }

    public function test_economic_destination_has_working_is_trashed_attribute(): void
    {
        $destination = EconomicDestinationFactory::new()->create();

        $this->assertFalse($destination->is_trashed);

        $destination->delete();

        $this->assertTrue($destination->fresh()->is_trashed);
    }
}
