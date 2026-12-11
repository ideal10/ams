<?php

namespace Tests\Admin\Feature;

use App\Enums\OfficeModule;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\Tenant;
use App\Office\Models\EntitySetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\TestCase;

class EntityCreationWizardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
    }

    protected function tearDown(): void
    {
        // Tenants created through the wizard get a real database; drop them.
        Tenant::query()->whereIn('id', DB::table('domains')->where('domain', 'like', 'wizard%')->pluck('tenant_id'))->get()->each->delete();

        parent::tearDown();
    }

    /**
     * Insert a tenant row directly, so no tenant database is provisioned.
     */
    private function tenantId(string $name = 'Alcaldía'): string
    {
        $id = (string) Str::ulid();
        DB::table('tenants')->insert(['id' => $id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Alcaldía de Cubarral',
            'slug' => 'cubarral',
            'subdomain' => 'wizardcubarral',
            'code' => null,
            'parent_id' => null,
            'entity_level_id' => null,
            'tenant_mode' => 'new',
            'tenant_id' => null,
            'is_active' => true,
            'is_office_enabled' => true,
            'is_counter_enabled' => true,
            'branding' => ['logo' => null, 'primary_color' => null, 'secondary_color' => null],
            'modules' => ['treasury'],
        ], $overrides);
    }

    public function test_the_wizard_page_gets_the_ams_and_financiero_domains(): void
    {
        config(['tenancy.subdomain_tenancy_domains' => ['webams.test'], 'services.financiero.host' => 'ideal-10.test']);

        $this->get(route('admin.entities.create'))
            ->assertInertia(fn ($page) => $page
                ->component('entities/Create')
                ->where('domainSuffix', 'webams.test')
                ->where('financieroDomain', 'ideal-10.test')
                ->has('tenants')
            );
    }

    public function test_the_wizard_creates_the_tenant_its_domain_and_the_entity(): void
    {
        $this->post(route('admin.entities.store'), $this->payload())
            ->assertRedirect(route('admin.entities.index'))
            ->assertSessionHas('admin.success', 'Entidad y tenant creados exitosamente');

        $entity = Entity::where('slug', 'cubarral')->sole();
        $tenant = $entity->tenant;

        $this->assertNotNull($tenant);
        $this->assertSame('Alcaldía de Cubarral', $tenant->name);
        $this->assertSame('Alcaldía de Cubarral', $tenant->run(fn () => EntitySetting::current()->entity), 'the tenant pipeline seeds the legal name');
        $this->assertSame(['wizardcubarral'], $tenant->domains()->pluck('domain')->all());
        $this->assertSame('wizardcubarral', $entity->subdomain, 'the new tenant subdomain is the entity subdomain');
        $this->assertTrue($entity->is_office_enabled);
        $this->assertTrue($entity->is_counter_enabled);
        $this->assertTrue(Feature::for($entity)->active(OfficeModule::Treasury->featureName()));
        $this->assertSame(1, Entity::count(), 'the wizard must not also provision a second entity');
    }

    public function test_a_new_tenant_needs_a_valid_free_subdomain(): void
    {
        DB::table('domains')->insert(['domain' => 'tomado', 'tenant_id' => $this->tenantId(), 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('admin.entities.store'), $this->payload(['subdomain' => 'tomado']))
            ->assertSessionHasErrors(['subdomain']);

        $this->post(route('admin.entities.store'), $this->payload(['subdomain' => 'con_guion_bajo']))
            ->assertSessionHasErrors(['subdomain']);

        $this->post(route('admin.entities.store'), $this->payload(['subdomain' => '']))
            ->assertSessionHasErrors(['subdomain']);

        $this->assertSame(0, Entity::count());
        $this->assertSame(1, Tenant::count());
    }

    public function test_the_wizard_ignores_the_business_fields_that_belong_to_office(): void
    {
        $this->post(route('admin.entities.store'), $this->payload([
            'new_tenant' => ['entity' => 'Municipio', 'identification_number' => '800000000-1'],
            'identification_number' => '800000000-1',
        ]))->assertRedirect(route('admin.entities.index'));

        $tenant = Entity::where('slug', 'cubarral')->sole()->tenant;
        $settings = $tenant->run(fn () => EntitySetting::current());

        $this->assertSame('Alcaldía de Cubarral', $settings->entity);
        $this->assertNull($settings->identification_number);
        $this->assertNull(DB::table('tenants')->where('id', $tenant->id)->value('identification_number'));
    }

    public function test_an_existing_tenant_must_be_chosen(): void
    {
        $this->post(route('admin.entities.store'), $this->payload(['tenant_mode' => 'existing']))
            ->assertSessionHasErrors(['tenant_id']);

        $this->assertSame(0, Tenant::count());
    }

    public function test_attaching_an_existing_tenant_ignores_the_new_tenant_details(): void
    {
        $tenantId = $this->tenantId('Existente');

        DB::table('domains')->insert(['domain' => 'existente', 'tenant_id' => $tenantId, 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('admin.entities.store'), $this->payload(['tenant_mode' => 'existing', 'tenant_id' => $tenantId, 'subdomain' => null]))
            ->assertRedirect(route('admin.entities.index'))
            ->assertSessionHas('admin.success', 'Entidad creada exitosamente');

        $entity = Entity::where('slug', 'cubarral')->sole();
        $this->assertSame($tenantId, $entity->tenant_id);
        $this->assertSame('existente', $entity->subdomain, 'the entity takes the tenant subdomain');
        $this->assertSame(1, Tenant::count());
    }

    public function test_without_a_tenant_a_sent_tenant_is_dropped_and_portals_are_refused(): void
    {
        $this->post(route('admin.entities.store'), $this->payload(['tenant_mode' => 'none', 'tenant_id' => $this->tenantId()]))
            ->assertSessionHasErrors(['is_office_enabled', 'is_counter_enabled']);

        $this->post(route('admin.entities.store'), $this->payload([
            'tenant_mode' => 'none',
            'subdomain' => null,
            'is_office_enabled' => false,
            'is_counter_enabled' => false,
        ]))->assertRedirect(route('admin.entities.index'));

        $entity = Entity::where('slug', 'cubarral')->sole();
        $this->assertNull($entity->tenant_id);
        $this->assertNull($entity->subdomain);
        $this->assertSame(1, Tenant::count());
    }

    public function test_editing_an_entity_never_creates_a_tenant(): void
    {
        $entity = Entity::factory()->create(['slug' => 'cubarral']);

        $this->put(route('admin.entities.update', $entity), $this->payload([
            'is_office_enabled' => false,
            'is_counter_enabled' => false,
        ]))->assertRedirect(route('admin.entities.index'));

        $this->assertSame(0, Tenant::count());
        $this->assertNull($entity->fresh()->tenant_id);
    }
}
