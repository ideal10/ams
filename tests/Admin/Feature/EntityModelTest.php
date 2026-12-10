<?php

namespace Tests\Admin\Feature;

use App\Enums\Portal;
use App\Models\Entity;
use App\Models\EntityLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EntityModelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{root: Entity, child: Entity, grandchild: Entity}
     */
    private function hierarchy(): array
    {
        $root = Entity::factory()->create(['name' => 'Gobernación']);
        $child = Entity::factory()->create(['name' => 'Alcaldía', 'parent_id' => $root->id]);
        $grandchild = Entity::factory()->create(['name' => 'Servicios públicos', 'parent_id' => $child->id]);

        return compact('root', 'child', 'grandchild');
    }

    public function test_ancestors_run_from_parent_to_root(): void
    {
        ['root' => $root, 'child' => $child, 'grandchild' => $grandchild] = $this->hierarchy();

        $this->assertSame([$child->id, $root->id], $grandchild->ancestors()->modelKeys());
        $this->assertSame([], $root->ancestors()->modelKeys());
    }

    public function test_descendants_cover_every_level_below(): void
    {
        ['root' => $root, 'child' => $child, 'grandchild' => $grandchild] = $this->hierarchy();

        $this->assertSame([$child->id, $grandchild->id], $root->descendants()->modelKeys());
        $this->assertSame([], $grandchild->descendants()->modelKeys());
    }

    public function test_an_entity_cannot_become_its_own_ancestor(): void
    {
        ['root' => $root, 'child' => $child, 'grandchild' => $grandchild] = $this->hierarchy();

        $this->assertTrue($root->wouldCreateCycleWith($root->id));
        $this->assertTrue($root->wouldCreateCycleWith($grandchild->id));
        $this->assertFalse($grandchild->wouldCreateCycleWith($root->id));
        $this->assertFalse($child->wouldCreateCycleWith(null));
    }

    public function test_levels_are_ordered_by_rank_then_name(): void
    {
        EntityLevel::factory()->create(['name' => 'Dependencia', 'sort_order' => 30]);
        EntityLevel::factory()->create(['name' => 'Municipio', 'sort_order' => 20]);
        EntityLevel::factory()->create(['name' => 'Departamento', 'sort_order' => 10]);

        $this->assertSame(['Departamento', 'Municipio', 'Dependencia'], EntityLevel::ordered()->pluck('name')->all());
    }

    public function test_the_site_directory_lists_only_active_listed_entities(): void
    {
        $listed = Entity::factory()->listed()->create();
        Entity::factory()->listed()->inactive()->create();
        Entity::factory()->create();

        $this->assertSame([$listed->id], Entity::listed()->pluck('id')->all());
        $this->assertFalse(Entity::factory()->create()->fresh()->is_listed, 'entities are unlisted by default');
    }

    public function test_portals_are_served_only_for_an_active_entity_with_a_tenant(): void
    {
        $attached = Entity::factory()->make(['tenant_id' => (string) Str::ulid(), 'is_office_enabled' => true]);
        $withoutTenant = Entity::factory()->make(['is_office_enabled' => true, 'is_counter_enabled' => true]);
        $inactive = Entity::factory()->inactive()->make(['tenant_id' => (string) Str::ulid(), 'is_office_enabled' => true]);

        $this->assertTrue($attached->isPortalEnabled(Portal::Office));
        $this->assertFalse($attached->isPortalEnabled(Portal::Counter));
        $this->assertSame([Portal::Office], $attached->enabledPortals());
        $this->assertSame([], $withoutTenant->enabledPortals());
        $this->assertFalse($inactive->isPortalEnabled(Portal::Office));
    }
}
