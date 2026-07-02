<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Treasury\PropertyTax\RateFilterType;
use App\Private\Models\PrivateUser;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\RateFilterFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class RateFilterControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_index_renders_with_rate_filters(): void
    {
        RateFilterFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.rate_filters.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/rate-filters/Index')
            ->has('rateFilters', 1)
            ->has('typeLabels')
        );
    }

    public function test_create_renders_with_form_data(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.rate_filters.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/rate-filters/Create')
            ->has('typeLabels')
            ->has('propertyTypes')
            ->has('economicDestinations')
            ->has('fiscalUnitRanges')
        );
    }

    public function test_store_creates_rate_filter(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.rate_filters.store'), [
                'type' => RateFilterType::STRATUM_MATCHES->value,
                'values' => [1, 2, 3],
            ]);

        $response->assertRedirect(route('private.treasury.property_tax_settings.rate_filters.index'));
        $this->assertDatabaseHas('property_tax_rate_filters', [
            'type' => RateFilterType::STRATUM_MATCHES->value,
        ]);
    }

    public function test_store_validates_type(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.rate_filters.store'), [
                'type' => 'invalid_type',
                'values' => [1],
            ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_edit_renders_with_filter_and_form_data(): void
    {
        $filter = RateFilterFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.rate_filters.edit', $filter));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/rate-filters/Edit')
            ->has('rateFilter')
            ->has('typeLabels')
        );
    }

    public function test_update_persists_changes(): void
    {
        $filter = RateFilterFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->put(route('private.treasury.property_tax_settings.rate_filters.update', $filter), [
                'type' => RateFilterType::ECONOMIC_DESTINATION_CODE_MATCHES->value,
                'values' => ['R', 'S'],
            ]);

        $response->assertRedirect(route('private.treasury.property_tax_settings.rate_filters.index'));
        $this->assertDatabaseHas('property_tax_rate_filters', [
            'id' => $filter->id,
            'type' => RateFilterType::ECONOMIC_DESTINATION_CODE_MATCHES->value,
        ]);
    }

    public function test_destroy_soft_deletes_filter(): void
    {
        $filter = RateFilterFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->delete(route('private.treasury.property_tax_settings.rate_filters.destroy', $filter));

        $response->assertRedirect(route('private.treasury.property_tax_settings.rate_filters.index'));
        $this->assertSoftDeleted('property_tax_rate_filters', ['id' => $filter->id]);
        $this->assertDatabaseCount('property_tax_rate_filters', 1);
    }

    public function test_index_returns_empty_list_when_no_filters_exist(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.rate_filters.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('rateFilters', 0)
        );
    }
}
