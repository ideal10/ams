<?php

namespace Tests\Admin\Feature;

use App\Enums\OfficeModule;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\EntityLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\TestCase;

class EntityControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
    }

    /**
     * Insert a tenant row directly, so no tenant database is provisioned.
     */
    private function tenantId(string $name = 'Alcaldía', ?string $domain = null): string
    {
        $id = (string) Str::ulid();
        DB::table('tenants')->insert(['id' => $id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        if ($domain !== null) {
            DB::table('domains')->insert(['domain' => $domain, 'tenant_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Alcaldía de Cubarral',
            'slug' => 'cubarral',
            'subdomain' => null,
            'code' => null,
            'parent_id' => null,
            'entity_level_id' => null,
            'tenant_id' => null,
            'is_active' => true,
            'is_listed' => true,
            'is_office_enabled' => false,
            'is_counter_enabled' => false,
            'branding' => ['logo' => null, 'primary_color' => '#112233', 'secondary_color' => null],
            'modules' => ['treasury', 'human_resources'],
        ], $overrides);
    }

    public function test_guests_are_redirected(): void
    {
        auth('admin')->logout();

        $this->get(route('admin.entities.index'))->assertRedirect();
        $this->get(route('admin.entity-levels.index'))->assertRedirect();
    }

    public function test_index_lists_and_searches_entities(): void
    {
        Entity::factory()->create(['name' => 'Gobernación del Meta']);
        Entity::factory()->create(['name' => 'Alcaldía de Granada']);

        $this->get(route('admin.entities.index', ['search' => 'Granada']))
            ->assertInertia(fn ($page) => $page
                ->component('entities/Index')
                ->has('entities.data', 1)
                ->where('entities.data.0.name', 'Alcaldía de Granada')
            );
    }

    public function test_create_offers_only_unattached_tenants(): void
    {
        $free = $this->tenantId('Libre');
        Entity::factory()->create(['tenant_id' => $this->tenantId('Ocupado')]);

        $this->get(route('admin.entities.create'))
            ->assertInertia(fn ($page) => $page
                ->component('entities/Create')
                ->where('tenants', [['id' => $free, 'name' => 'Libre']])
                ->has('availableModules', count(OfficeModule::cases()))
            );
    }

    public function test_store_creates_an_entity_with_portals_and_modules(): void
    {
        $tenantId = $this->tenantId();
        $level = EntityLevel::factory()->create();

        $this->post(route('admin.entities.store'), $this->payload([
            'tenant_id' => $tenantId,
            'entity_level_id' => $level->id,
            'is_office_enabled' => true,
            'is_counter_enabled' => true,
            'modules' => ['treasury'],
        ]))->assertRedirect(route('admin.entities.index'));

        $entity = Entity::where('slug', 'cubarral')->sole();
        $this->assertSame($tenantId, $entity->tenant_id);
        $this->assertSame($level->id, $entity->entity_level_id);
        $this->assertTrue($entity->is_listed);
        $this->assertTrue($entity->is_office_enabled);
        $this->assertSame('#112233', $entity->branding['primary_color']);
        $this->assertTrue(Feature::for($entity)->active(OfficeModule::Treasury->featureName()));
        $this->assertFalse(Feature::for($entity)->active(OfficeModule::HumanResources->featureName()));
    }

    public function test_a_directory_only_entity_may_have_a_free_dns_label_as_subdomain(): void
    {
        Entity::factory()->create(['subdomain' => 'tomado']);

        $this->post(route('admin.entities.store'), $this->payload(['subdomain' => 'tomado']))->assertSessionHasErrors('subdomain');
        $this->post(route('admin.entities.store'), $this->payload(['subdomain' => '-guion']))->assertSessionHasErrors('subdomain');
        $this->post(route('admin.entities.store'), $this->payload(['subdomain' => 'con.punto']))->assertSessionHasErrors('subdomain');
        $this->post(route('admin.entities.store'), $this->payload(['subdomain' => str_repeat('a', 64)]))->assertSessionHasErrors('subdomain');

        $this->post(route('admin.entities.store'), $this->payload(['subdomain' => ' Cubarral-Meta ']))->assertSessionHasNoErrors();

        $this->assertSame('cubarral-meta', Entity::where('slug', 'cubarral')->sole()->subdomain);
    }

    public function test_with_a_tenant_the_subdomain_is_the_tenant_subdomain(): void
    {
        $tenantId = $this->tenantId('Con dominio', 'cubarral.webams.test');

        $this->post(route('admin.entities.store'), $this->payload(['tenant_id' => $tenantId, 'subdomain' => 'otro']))
            ->assertSessionHasErrors(['subdomain' => 'Con un tenant, el subdominio debe ser el del tenant: cubarral.']);

        $this->post(route('admin.entities.store'), $this->payload(['tenant_id' => $tenantId]))->assertSessionHasNoErrors();

        $this->assertSame('cubarral', Entity::where('slug', 'cubarral')->sole()->subdomain);
    }

    public function test_a_tenant_without_domains_leaves_the_entity_without_subdomain(): void
    {
        $tenantId = $this->tenantId('Sin dominio');

        $this->post(route('admin.entities.store'), $this->payload(['tenant_id' => $tenantId, 'subdomain' => 'cubarral']))
            ->assertSessionHasErrors('subdomain');

        $this->post(route('admin.entities.store'), $this->payload(['tenant_id' => $tenantId]))->assertSessionHasNoErrors();

        $this->assertNull(Entity::where('slug', 'cubarral')->sole()->subdomain);
    }

    public function test_update_keeps_its_own_subdomain(): void
    {
        $entity = Entity::factory()->create(['slug' => 'cubarral', 'subdomain' => 'cubarral']);

        $this->put(route('admin.entities.update', $entity), $this->payload(['subdomain' => 'cubarral']))->assertSessionHasNoErrors();
        $this->put(route('admin.entities.update', $entity), $this->payload(['subdomain' => null]))->assertSessionHasNoErrors();

        $this->assertNull($entity->fresh()->subdomain);
    }

    public function test_portals_require_a_tenant(): void
    {
        $this->post(route('admin.entities.store'), $this->payload(['is_office_enabled' => true, 'is_counter_enabled' => true]))
            ->assertSessionHasErrors(['is_office_enabled', 'is_counter_enabled']);

        $this->assertSame(0, Entity::count());
    }

    public function test_store_rejects_invalid_input(): void
    {
        Entity::factory()->create(['slug' => 'cubarral']);

        $this->post(route('admin.entities.store'), $this->payload([
            'slug' => 'cubarral',
            'tenant_id' => (string) Str::ulid(),
            'branding' => ['primary_color' => 'red'],
            'is_listed' => 'tal vez',
            'modules' => ['payroll'],
        ]))->assertSessionHasErrors(['slug', 'tenant_id', 'is_listed', 'branding.primary_color', 'modules.0']);
    }

    public function test_a_tenant_can_belong_to_only_one_entity(): void
    {
        $tenantId = $this->tenantId();
        Entity::factory()->create(['tenant_id' => $tenantId]);

        $this->post(route('admin.entities.store'), $this->payload(['tenant_id' => $tenantId]))
            ->assertSessionHasErrors('tenant_id');
    }

    public function test_edit_shows_the_entity_its_modules_and_its_own_tenant(): void
    {
        $tenantId = $this->tenantId('Propio');
        $entity = Entity::factory()->create(['tenant_id' => $tenantId]);
        Entity::factory()->create(['parent_id' => $entity->id]);
        $other = Entity::factory()->create();
        Feature::for($entity)->deactivate(OfficeModule::HumanResources->featureName());

        $this->get(route('admin.entities.edit', $entity))
            ->assertInertia(fn ($page) => $page
                ->component('entities/Edit')
                ->where('entity.id', $entity->id)
                ->where('urls', ['financiero' => null, 'counter' => null, 'office' => null])
                ->where('modules', ['treasury'])
                ->where('tenants', [['id' => $tenantId, 'name' => 'Propio']])
                ->where('parents', [['id' => $other->id, 'name' => $other->name]])
            );
    }

    public function test_edit_shows_the_links_built_from_the_subdomain(): void
    {
        config(['services.financiero' => ['scheme' => 'https', 'host' => 'ideal-10.test', 'port' => null], 'tenancy.subdomain_tenancy_domains' => ['webams.test'], 'app.url' => 'https://ideal-10.test']);
        $entity = Entity::factory()->create(['subdomain' => 'cubarral', 'tenant_id' => $this->tenantId('Cubarral', 'cubarral'), 'is_counter_enabled' => true]);

        $this->get(route('admin.entities.edit', $entity))
            ->assertInertia(fn ($page) => $page->where('urls', [
                'financiero' => 'https://cubarral.ideal-10.test',
                'counter' => 'https://cubarral.webams.test',
                'office' => null,
            ]));
    }

    public function test_update_changes_the_entity_and_its_modules(): void
    {
        $entity = Entity::factory()->create();

        $this->put(route('admin.entities.update', $entity), $this->payload(['name' => 'Nuevo nombre', 'is_listed' => false, 'modules' => []]))
            ->assertRedirect(route('admin.entities.index'));

        $this->assertSame('Nuevo nombre', $entity->fresh()->name);
        $this->assertFalse($entity->fresh()->is_listed);
        Feature::flushCache();
        $this->assertFalse(Feature::for($entity)->active(OfficeModule::Treasury->featureName()));
    }

    public function test_update_keeps_its_own_slug_and_tenant(): void
    {
        $tenantId = $this->tenantId();
        $entity = Entity::factory()->create(['slug' => 'cubarral', 'tenant_id' => $tenantId]);

        $this->put(route('admin.entities.update', $entity), $this->payload(['tenant_id' => $tenantId]))
            ->assertSessionHasNoErrors();
    }

    public function test_update_rejects_a_parent_that_would_close_a_loop(): void
    {
        $root = Entity::factory()->create();
        $child = Entity::factory()->create(['parent_id' => $root->id]);

        $this->put(route('admin.entities.update', $root), $this->payload(['slug' => $root->slug, 'parent_id' => $child->id]))
            ->assertSessionHasErrors('parent_id');
        $this->put(route('admin.entities.update', $root), $this->payload(['slug' => $root->slug, 'parent_id' => $root->id]))
            ->assertSessionHasErrors('parent_id');
    }

    public function test_destroy_deletes_the_entity_and_detaches_children(): void
    {
        $entity = Entity::factory()->create();
        $child = Entity::factory()->create(['parent_id' => $entity->id]);

        $this->delete(route('admin.entities.destroy', $entity))->assertRedirect();

        $this->assertModelMissing($entity);
        $this->assertNull($child->fresh()->parent_id);
    }

    public function test_levels_can_be_managed(): void
    {
        $this->post(route('admin.entity-levels.store'), ['name' => 'Municipio', 'sort_order' => 20])->assertRedirect();
        $level = EntityLevel::where('name', 'Municipio')->sole();
        $entity = Entity::factory()->create(['entity_level_id' => $level->id]);

        $this->get(route('admin.entity-levels.index'))
            ->assertInertia(fn ($page) => $page
                ->component('entity-levels/Index')
                ->where('levels.0.name', 'Municipio')
                ->where('levels.0.entities_count', 1)
            );

        $this->put(route('admin.entity-levels.update', $level), ['name' => 'Municipios', 'sort_order' => 5])->assertRedirect();
        $this->assertSame('Municipios', $level->fresh()->name);

        $this->post(route('admin.entity-levels.store'), ['name' => 'Municipios', 'sort_order' => 1])
            ->assertSessionHasErrors('name');

        $this->delete(route('admin.entity-levels.destroy', $level))->assertRedirect();
        $this->assertModelMissing($level);
        $this->assertNull($entity->fresh()->entity_level_id);
    }
}
