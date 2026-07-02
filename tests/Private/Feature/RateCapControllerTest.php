<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Treasury\PropertyTax\RateCapType;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\RateCap;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\RateCapFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class RateCapControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_index_renders_with_rate_caps_ordered_by_priority(): void
    {
        RateCapFactory::new()->create(['priority' => 200]);
        RateCapFactory::new()->create(['priority' => 50]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.rate_caps.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/rate-caps/Index')
            ->has('rateCaps', 2)
            ->where('rateCaps.0.priority', 50)
            ->where('rateCaps.1.priority', 200)
            ->has('typeLabels')
        );
    }

    public function test_create_renders_with_type_labels(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.rate_caps.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/rate-caps/Create')
            ->has('typeLabels')
        );
    }

    public function test_store_creates_rate_cap_with_correct_values(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.rate_caps.store'), [
                'type' => RateCapType::LAW44_OF_1990->value,
                'percentage' => 80.0,
                'priority' => 50,
            ]);

        $response->assertRedirect(route('private.treasury.property_tax_settings.rate_caps.index'));

        $cap = RateCap::first();
        $this->assertSame(RateCapType::LAW44_OF_1990, $cap->type);
        $this->assertEquals([80.0], $cap->values);
        $this->assertSame(50, $cap->priority);
    }

    public function test_store_validates_type(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.rate_caps.store'), [
                'type' => 'bogus_type',
                'percentage' => 80,
                'priority' => 100,
            ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_store_validates_percentage_required(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.rate_caps.store'), [
                'type' => RateCapType::PREV_AMOUNT_PERCENTAGE->value,
                'priority' => 100,
            ]);

        $response->assertSessionHasErrors('percentage');
    }

    public function test_edit_renders_with_cap_and_type_labels(): void
    {
        $cap = RateCapFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.rate_caps.edit', $cap));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/rate-caps/Edit')
            ->has('rateCap')
            ->has('typeLabels')
        );
    }

    public function test_update_persists_changes(): void
    {
        $cap = RateCapFactory::new()->create(['priority' => 100]);

        $response = $this->actingAs($this->user, 'private')
            ->put(route('private.treasury.property_tax_settings.rate_caps.update', $cap), [
                'type' => RateCapType::PREV_AMOUNT_PERCENTAGE_INCREASE->value,
                'percentage' => 50.0,
                'priority' => 75,
            ]);

        $response->assertRedirect(route('private.treasury.property_tax_settings.rate_caps.index'));
        $cap->refresh();
        $this->assertSame(RateCapType::PREV_AMOUNT_PERCENTAGE_INCREASE, $cap->type);
        $this->assertEquals([50.0], $cap->values);
        $this->assertSame(75, $cap->priority);
    }

    public function test_destroy_soft_deletes_cap(): void
    {
        $cap = RateCapFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->delete(route('private.treasury.property_tax_settings.rate_caps.destroy', $cap));

        $response->assertRedirect(route('private.treasury.property_tax_settings.rate_caps.index'));
        $this->assertSoftDeleted('property_tax_rate_caps', ['id' => $cap->id]);
    }
}
