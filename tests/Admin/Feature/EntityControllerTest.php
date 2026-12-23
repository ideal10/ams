<?php

namespace Tests\Admin\Feature;

use App\Enums\EntityLinkKind;
use App\Enums\OfficeModule;
use App\Enums\TenantFeature;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\EntityLevel;
use App\Models\Tenant;
use App\Site\Models\Client;
use App\Site\Models\EntityLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
            'modules' => ['treasury', 'human_resources'],
        ], $overrides);
    }

    public function test_guests_are_redirected(): void
    {
        auth('admin')->logout();

        $this->get(route('admin.entity-directory.index'))->assertRedirect();
        $this->get(route('admin.entity-levels.index'))->assertRedirect();
    }

    public function test_the_old_entity_index_leads_to_the_directory(): void
    {
        $this->get('/admin/entities')->assertRedirect('/admin/directorio-entidades');
    }

    /**
     * Cached routes (production) match in order of registration, unlike
     * uncached ones: an earlier route for the same address would win.
     */
    public function test_creating_an_entity_reaches_the_controller_with_cached_routes(): void
    {
        ['compiled' => $compiled, 'attributes' => $attributes] = app('router')->getRoutes()->compile();

        $routes = (new CompiledRouteCollection($compiled, $attributes))
            ->setRouter(app('router'))
            ->setContainer(app());

        $route = $routes->match(Request::create('/admin/entities', 'POST'));

        $this->assertSame('admin.entities.store', $route->getName());
    }

    public function test_the_directory_lists_every_entity_with_its_accesses_links_and_search_text(): void
    {
        config(['services.financiero' => ['scheme' => 'https', 'host' => 'ideal-10.test', 'port' => null], 'tenancy.subdomain_tenancy_domains' => ['webams.test'], 'app.url' => 'https://ideal-10.test']);
        $level = EntityLevel::factory()->create(['name' => 'Municipio']);
        $parent = Entity::factory()->create(['name' => 'Gobernación del Meta', 'is_listed' => false]);
        $entity = Entity::factory()->create([
            'name' => 'Alcaldía de Granada',
            'slug' => 'granada',
            'code' => null,
            'subdomain' => 'granada',
            'parent_id' => $parent->id,
            'entity_level_id' => $level->id,
            'tenant_id' => $this->tenantId('Granada', 'granada'),
            'is_counter_enabled' => true,
            'is_office_enabled' => false,
        ]);
        EntityLink::factory()->for($entity)->create(['name' => 'Sitio web', 'href' => 'https://granada-meta.gov.co']);

        $this->get(route('admin.entity-directory.index'))
            ->assertInertia(fn ($page) => $page
                ->component('entity-directory/Index')
                ->where('summary', '2 entidades · 1 enlace en total')
                ->has('entities', 2)
                ->where('entities.0.name', 'Alcaldía de Granada')
                ->where('entities.0.search', 'alcaldia de granada granada  granada')
                ->where('entities.0.level', 'Municipio')
                ->where('entities.0.parentId', $parent->id)
                ->where('entities.0.tenant', 'Granada')
                ->where('entities.0.linksLabel', '1 enlace')
                ->where('entities.0.access', [
                    'counter' => 'https://granada.webams.test',
                    'office' => null,
                    'financiero' => 'https://granada.ideal-10.test',
                ])
                ->where('entities.0.links.0.host', 'granada-meta.gov.co')
                ->where('entities.1.name', 'Gobernación del Meta')
                ->where('entities.1.tenant', null)
            );
    }

    public function test_the_directory_needs_the_entities_view_permission(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin')
            ->get(route('admin.entity-directory.index'))
            ->assertForbidden();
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
        ]))->assertSessionHas('admin.status', 'Entidad creada.');

        $entity = Entity::where('slug', 'cubarral')->sole();
        $this->assertSame($tenantId, $entity->tenant_id);
        $this->assertSame($level->id, $entity->entity_level_id);
        $this->assertTrue($entity->is_listed);
        $this->assertTrue($entity->is_office_enabled);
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
            'is_listed' => 'tal vez',
            'modules' => ['payroll'],
            'client_id' => 999,
            'logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
            'links' => [['name' => '', 'href' => 'no es un enlace']],
        ]))->assertSessionHasErrors(['slug', 'tenant_id', 'is_listed', 'modules.0', 'client_id', 'logo', 'links.0.name', 'links.0.href']);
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
        $tenantId = $this->tenantId('Propio', 'propio');
        $entity = Entity::factory()->create(['tenant_id' => $tenantId]);
        Entity::factory()->create(['parent_id' => $entity->id]);
        $other = Entity::factory()->create();
        Feature::for($entity)->deactivate(OfficeModule::HumanResources->featureName());

        $this->get(route('admin.entities.edit', $entity))
            ->assertInertia(fn ($page) => $page
                ->component('entities/Edit')
                ->where('entity.id', $entity->id)
                ->where('urls', ['financiero' => null, 'counter' => null, 'office' => null])
                ->where('modules', ['treasury', 'document_management'])
                ->where('tenants', [['id' => $tenantId, 'name' => 'Propio']])
                ->where('parents', [['id' => $other->id, 'name' => $other->name]])
                ->where('tenant.id', $tenantId)
                ->where('tenant.name', 'Propio')
                ->where('tenant.domains', ['propio'])
                // tenant-settings is off: Admin still edits the business data and images.
                ->where('tenant.managesEntitySettings', true)
                ->where('tenant.settings.entity', null)
                ->where('tenant.images', ['logo' => null, 'signature' => null])
                // Payment settings are kept centrally, so a tenant without a database still has a count.
                ->where('integrations.paymentSettings', ['total' => 0, 'active' => 0])
                ->where('integrations.financiero', ['hasApiToken' => false, 'hasServiceToken' => false])
                ->missing('entity.branding')
            );
    }

    public function test_edit_leaves_the_business_data_to_office_once_tenant_settings_is_on(): void
    {
        $tenantId = $this->tenantId('Propio', 'propio');
        DB::table('tenants')->where('id', $tenantId)->update(['slogan' => 'Progreso']);
        $entity = Entity::factory()->create(['tenant_id' => $tenantId]);

        $this->get(route('admin.entities.edit', $entity))
            ->assertInertia(fn ($page) => $page->where('tenant.settings.slogan', 'Progreso'));

        TenantFeature::TenantSettings->activate(Tenant::findOrFail($tenantId));

        $this->get(route('admin.entities.edit', $entity))
            ->assertInertia(fn ($page) => $page
                ->where('tenant.managesEntitySettings', false)
                ->where('tenant.settings', null)
                ->where('tenant.images', null)
            );
    }

    public function test_edit_offers_the_logo_its_links_and_the_clients(): void
    {
        $client = Client::factory()->create(['name' => 'Concejo de Cubarral']);
        $entity = Entity::factory()->create(['client_id' => $client->id, 'branding' => ['logo' => null]]);
        $link = EntityLink::factory()->for($entity)->create(['name' => 'Sitio web', 'href' => 'https://cubarral.gov.co', 'client_id' => $client->id]);

        $this->get(route('admin.entities.edit', $entity))
            ->assertInertia(fn ($page) => $page
                ->where('identity', ['uploaded' => null, 'clientId' => $client->id])
                ->where('rows', [['id' => $link->id, 'name' => 'Sitio web', 'href' => 'https://cubarral.gov.co', 'clientId' => $client->id]])
                ->where('clients.0.name', 'Concejo de Cubarral')
                ->where('tenant', null)
                ->where('integrations', null)
            );
    }

    public function test_the_logo_is_an_upload_or_a_client_logo_and_the_colours_are_kept(): void
    {
        Storage::fake('public');
        $client = Client::factory()->create();
        $entity = Entity::factory()->create(['slug' => 'cubarral', 'branding' => ['logo' => null, 'primary_color' => '#112233']]);

        $this->put(route('admin.entities.update', $entity), $this->payload(['logo' => UploadedFile::fake()->image('logo.png')]))->assertSessionHasNoErrors();
        $uploaded = $entity->fresh()->branding['logo'];
        Storage::disk('public')->assertExists($uploaded);
        $this->assertSame('#112233', $entity->fresh()->branding['primary_color'], 'the colours are no longer edited but stay');

        // Saving without touching the logo keeps it.
        $this->put(route('admin.entities.update', $entity), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame($uploaded, $entity->fresh()->branding['logo']);

        // Choosing a client drops the upload.
        $this->put(route('admin.entities.update', $entity), $this->payload(['client_id' => $client->id]))->assertSessionHasNoErrors();
        $this->assertNull($entity->fresh()->branding['logo']);
        $this->assertSame($client->id, $entity->fresh()->client_id);
        Storage::disk('public')->assertMissing($uploaded);

        // Removing the logo leaves the initials.
        $this->put(route('admin.entities.update', $entity), $this->payload(['remove_logo' => true]))->assertSessionHasNoErrors();
        $this->assertNull($entity->fresh()->client_id);
        $this->assertNull($entity->fresh()->logo_url);
    }

    public function test_update_syncs_the_product_links(): void
    {
        $entity = Entity::factory()->create(['slug' => 'cubarral']);
        $kept = EntityLink::factory()->for($entity)->create(['name' => 'Viejo', 'order' => 1]);
        $dropped = EntityLink::factory()->for($entity)->create(['order' => 2]);

        $this->put(route('admin.entities.update', $entity), $this->payload(['links' => [
            ['name' => 'Sede electrónica', 'href' => 'sede.cubarral.gov.co'],
            ['id' => $kept->id, 'name' => 'Sitio web', 'href' => 'https://cubarral.gov.co'],
            ['name' => 'Archivos', 'href' => 'ftp://archivos.cubarral.gov.co'],
        ]]))->assertSessionHasNoErrors();

        $links = $entity->links()->get();
        $this->assertSame(['Sede electrónica', 'Sitio web', 'Archivos'], $links->pluck('name')->all());
        $this->assertSame('https://sede.cubarral.gov.co', $links[0]->href, 'a link without a scheme gets https://');
        $this->assertSame($kept->id, $links[1]->id);
        $this->assertSame([EntityLinkKind::Website, EntityLinkKind::Website, EntityLinkKind::Other], $links->pluck('kind')->all());
        $this->assertModelMissing($dropped);

        // A form without rows removes them all.
        $this->put(route('admin.entities.update', $entity), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(0, $entity->links()->count());
    }

    public function test_an_attached_tenant_cannot_be_changed_or_removed(): void
    {
        $tenantId = $this->tenantId('Propio');
        $entity = Entity::factory()->create(['slug' => 'cubarral', 'tenant_id' => $tenantId]);

        $this->put(route('admin.entities.update', $entity), $this->payload(['tenant_id' => null]))
            ->assertSessionHasErrors(['tenant_id' => 'El tenant de la entidad no se puede cambiar ni quitar.']);
        $this->put(route('admin.entities.update', $entity), $this->payload(['tenant_id' => $this->tenantId('Otro')]))
            ->assertSessionHasErrors('tenant_id');

        $this->assertSame($tenantId, $entity->fresh()->tenant_id);
    }

    public function test_an_entity_without_a_tenant_can_attach_a_free_one(): void
    {
        $tenantId = $this->tenantId('Libre', 'libre');
        $entity = Entity::factory()->create(['slug' => 'cubarral']);

        $this->put(route('admin.entities.update', $entity), $this->payload(['tenant_mode' => 'existing', 'tenant_id' => $tenantId]))
            ->assertSessionHasNoErrors();

        $this->assertSame($tenantId, $entity->fresh()->tenant_id);
        $this->assertSame('libre', $entity->fresh()->subdomain);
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
            ->assertRedirect(route('admin.entities.edit', $entity))
            ->assertSessionHas('admin.status', 'Cambios guardados.');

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

        $this->delete(route('admin.entities.destroy', $entity))->assertRedirect(route('admin.entity-directory.index'));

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
