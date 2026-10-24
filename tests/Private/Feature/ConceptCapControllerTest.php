<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Treasury\PropertyTax\ConceptCapType;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\ConceptCap;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\ConceptCapFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class ConceptCapControllerTest extends TenantTestCase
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
        ConceptCapFactory::new()->create(['priority' => 200]);
        ConceptCapFactory::new()->create(['priority' => 50]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.concept_caps.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/concept-caps/Index')
            ->has('conceptCaps', 2)
            ->where('conceptCaps.0.priority', 50)
            ->where('conceptCaps.1.priority', 200)
            ->has('typeLabels')
        );
    }

    public function test_create_renders_with_type_labels(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.concept_caps.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/concept-caps/Create')
            ->has('typeLabels')
        );
    }

    public function test_store_creates_rate_cap_with_correct_values(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.concept_caps.store'), [
                'type' => ConceptCapType::LAW44_OF_1990->value,
                'percentage' => 80.0,
                'priority' => 50,
            ]);

        $response->assertRedirect(route('private.treasury.property_tax_settings.concept_caps.index'));

        $cap = ConceptCap::first();
        $this->assertSame(ConceptCapType::LAW44_OF_1990, $cap->type);
        $this->assertEquals([80.0], $cap->values);
        $this->assertSame(50, $cap->priority);
    }

    public function test_store_validates_type(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.concept_caps.store'), [
                'type' => 'bogus_type',
                'percentage' => 80,
                'priority' => 100,
            ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_store_validates_percentage_required(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.concept_caps.store'), [
                'type' => ConceptCapType::PREV_AMOUNT_PERCENTAGE->value,
                'priority' => 100,
            ]);

        $response->assertSessionHasErrors('percentage');
    }

    public function test_edit_renders_with_cap_and_type_labels(): void
    {
        $cap = ConceptCapFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_tax_settings.concept_caps.edit', $cap));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/settings/concept-caps/Edit')
            ->has('conceptCap')
            ->has('typeLabels')
        );
    }

    public function test_update_persists_changes(): void
    {
        $cap = ConceptCapFactory::new()->create(['priority' => 100]);

        $response = $this->actingAs($this->user, 'private')
            ->put(route('private.treasury.property_tax_settings.concept_caps.update', $cap), [
                'type' => ConceptCapType::PREV_AMOUNT_PERCENTAGE_INCREASE->value,
                'percentage' => 50.0,
                'priority' => 75,
            ]);

        $response->assertRedirect(route('private.treasury.property_tax_settings.concept_caps.index'));
        $cap->refresh();
        $this->assertSame(ConceptCapType::PREV_AMOUNT_PERCENTAGE_INCREASE, $cap->type);
        $this->assertEquals([50.0], $cap->values);
        $this->assertSame(75, $cap->priority);
    }

    public function test_store_keeps_the_exempt_destination_codes_in_the_cap_values(): void
    {
        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.property_tax_settings.concept_caps.store'), [
                'type' => ConceptCapType::LAW44_OF_1990->value,
                'percentage' => 100,
                'priority' => 50,
                'exempt_destination_codes' => ['Q', 'R'],
            ])
            ->assertRedirect();

        $this->assertEquals([100.0, ['Q', 'R']], ConceptCap::first()->values);
    }

    public function test_update_without_exempt_codes_keeps_the_ones_the_cap_already_has(): void
    {
        $cap = ConceptCapFactory::new()->create(['type' => ConceptCapType::LAW1995_OF_2019, 'values' => [100.0, ['R', 'S']], 'priority' => 100]);

        $this->actingAs($this->user, 'private')
            ->put(route('private.treasury.property_tax_settings.concept_caps.update', $cap), [
                'type' => ConceptCapType::LAW1995_OF_2019->value,
                'percentage' => 35,
                'priority' => 100,
            ])
            ->assertRedirect();

        $this->assertEquals([35.0, ['R', 'S']], $cap->fresh()->values);
    }

    public function test_update_can_replace_the_exempt_destination_codes(): void
    {
        $cap = ConceptCapFactory::new()->create(['type' => ConceptCapType::LAW1995_OF_2019, 'values' => [100.0, ['R', 'S']], 'priority' => 100]);

        $this->actingAs($this->user, 'private')
            ->put(route('private.treasury.property_tax_settings.concept_caps.update', $cap), [
                'type' => ConceptCapType::LAW1995_OF_2019->value,
                'percentage' => 100,
                'priority' => 100,
                'exempt_destination_codes' => ['Q', 'R'],
            ])
            ->assertRedirect();

        $this->assertEquals([100.0, ['Q', 'R']], $cap->fresh()->values);
    }

    public function test_destroy_soft_deletes_cap(): void
    {
        $cap = ConceptCapFactory::new()->create();

        $response = $this->actingAs($this->user, 'private')
            ->delete(route('private.treasury.property_tax_settings.concept_caps.destroy', $cap));

        $response->assertRedirect(route('private.treasury.property_tax_settings.concept_caps.index'));
        $this->assertSoftDeleted('property_tax_concept_caps', ['id' => $cap->id]);
    }

    /**
     * @param  array<int, array{key: string, label: string, passed: bool}>  $conditions
     */
    private function conditionPassed(array $conditions, string $key): ?bool
    {
        foreach ($conditions as $condition) {
            if ($condition['key'] === $key) {
                return $condition['passed'];
            }
        }

        return null;
    }

    public function test_debug_applies_law44_cap_when_guards_pass(): void
    {
        $cap = ConceptCapFactory::new()->law44()->create();

        $response = $this->actingAs($this->user, 'private')
            ->postJson(route('private.treasury.property_tax_settings.concept_caps.debug', $cap), [
                'base_amount' => 2000,
                'previous_amount' => 1000,
            ]);

        $response->assertOk();
        $response->assertJson(['applied' => true, 'original' => 2000, 'capped' => 1800, 'reduction' => 200]);
        $this->assertTrue($this->conditionPassed($response->json('conditions'), 'has_previous_assessment'));
        $this->assertTrue($this->conditionPassed($response->json('conditions'), 'has_usable_baseline'));
    }

    public function test_debug_skips_law1995_when_law44_did_not_bind_the_previous_year(): void
    {
        $cap = ConceptCapFactory::new()->create(['type' => ConceptCapType::LAW1995_OF_2019, 'values' => [80.0]]);

        $response = $this->actingAs($this->user, 'private')
            ->postJson(route('private.treasury.property_tax_settings.concept_caps.debug', $cap), [
                'base_amount' => 2000,
                'previous_amount' => 1000,
                'previous_year_bound_law44' => false,
            ]);

        $response->assertOk();
        $response->assertJson(['applied' => false]);
        $this->assertFalse($this->conditionPassed($response->json('conditions'), 'previous_year_bound_law44'));
    }

    public function test_debug_applies_backlog_bypasses_the_previous_year_law44_requirement(): void
    {
        $cap = ConceptCapFactory::new()->create(['type' => ConceptCapType::LAW1995_OF_2019, 'values' => [80.0]]);

        $response = $this->actingAs($this->user, 'private')
            ->postJson(route('private.treasury.property_tax_settings.concept_caps.debug', $cap), [
                'base_amount' => 2000,
                'previous_amount' => 1000,
                'previous_year_bound_law44' => false,
                'applies_backlog' => true,
            ]);

        $response->assertOk();
        $response->assertJson(['applied' => true, 'capped' => 1800]);
        $this->assertTrue($this->conditionPassed($response->json('conditions'), 'previous_year_bound_law44'));
    }

    public function test_debug_skips_law1995_for_a_large_rural_property(): void
    {
        $cap = ConceptCapFactory::new()->create(['type' => ConceptCapType::LAW1995_OF_2019, 'values' => [80.0]]);

        $response = $this->actingAs($this->user, 'private')
            ->postJson(route('private.treasury.property_tax_settings.concept_caps.debug', $cap), [
                'base_amount' => 2000,
                'previous_amount' => 1000,
                'previous_year_bound_law44' => true,
                'is_large_rural_property' => true,
            ]);

        $response->assertOk();
        $response->assertJson(['applied' => false]);
        $this->assertFalse($this->conditionPassed($response->json('conditions'), 'not_large_rural_property'));
    }

    public function test_debug_skips_law1995_for_an_exempt_destination(): void
    {
        $cap = ConceptCapFactory::new()->create(['type' => ConceptCapType::LAW1995_OF_2019, 'values' => [80.0]]);

        $response = $this->actingAs($this->user, 'private')
            ->postJson(route('private.treasury.property_tax_settings.concept_caps.debug', $cap), [
                'base_amount' => 2000,
                'previous_amount' => 1000,
                'previous_year_bound_law44' => true,
                'economic_destination_code' => 'R',
            ]);

        $response->assertOk();
        $response->assertJson(['applied' => false]);
        $this->assertFalse($this->conditionPassed($response->json('conditions'), 'not_exempt_destination'));
    }
}
