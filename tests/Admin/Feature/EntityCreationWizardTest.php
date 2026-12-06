<?php

namespace Tests\Admin\Feature;

use App\Enums\OfficeModule;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\Tenant;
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

        $this->actingAs(AdminUser::factory()->create(), 'admin');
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
            'code' => null,
            'parent_id' => null,
            'entity_level_id' => null,
            'tenant_mode' => 'new',
            'tenant_id' => null,
            'new_tenant' => [
                'domain' => 'wizardcubarral',
                'entity' => 'Municipio',
                'department' => 'Meta',
                'identification_number' => '800000000-1',
                'slogan' => 'Cubarral avanza',
                'address' => 'Calle 1',
                'email' => 'alcaldia@example.test',
                'website' => 'https://example.test',
                'phone_number' => null,
            ],
            'is_active' => true,
            'is_office_enabled' => true,
            'is_counter_enabled' => true,
            'branding' => ['logo' => null, 'primary_color' => null, 'secondary_color' => null],
            'modules' => ['treasury'],
        ], $overrides);
    }

    public function test_the_wizard_page_gets_the_domain_suffix(): void
    {
        $this->get(route('admin.entities.create'))
            ->assertInertia(fn ($page) => $page
                ->component('entities/Create')
                ->where('domainSuffix', parse_url(route('admin.entities.create'), PHP_URL_HOST))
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
        $this->assertSame('Municipio', $tenant->entity);
        $this->assertSame('800000000-1', $tenant->identification_number);
        $this->assertSame(['wizardcubarral'], $tenant->domains()->pluck('domain')->all());
        $this->assertTrue($entity->is_office_enabled);
        $this->assertTrue($entity->is_counter_enabled);
        $this->assertTrue(Feature::for($entity)->active(OfficeModule::Treasury->featureName()));
        $this->assertSame(1, Entity::count(), 'the wizard must not also provision a second entity');
    }

    public function test_a_new_tenant_needs_its_details_and_a_valid_free_subdomain(): void
    {
        DB::table('domains')->insert(['domain' => 'tomado', 'tenant_id' => $this->tenantId(), 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('admin.entities.store'), $this->payload(['new_tenant' => [
            'domain' => 'tomado',
            'department' => '',
            'email' => 'no-es-correo',
            'website' => 'no-es-url',
        ]]))->assertSessionHasErrors(['new_tenant.domain', 'new_tenant.department', 'new_tenant.email', 'new_tenant.website']);

        $this->post(route('admin.entities.store'), $this->payload(['new_tenant' => ['domain' => 'Con Espacios']]))
            ->assertSessionHasErrors(['new_tenant.domain']);

        $this->assertSame(0, Entity::count());
        $this->assertSame(1, Tenant::count());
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

        $this->post(route('admin.entities.store'), $this->payload(['tenant_mode' => 'existing', 'tenant_id' => $tenantId]))
            ->assertRedirect(route('admin.entities.index'))
            ->assertSessionHas('admin.success', 'Entidad creada exitosamente');

        $this->assertSame($tenantId, Entity::where('slug', 'cubarral')->sole()->tenant_id);
        $this->assertSame(1, Tenant::count());
    }

    public function test_without_a_tenant_a_sent_tenant_is_dropped_and_portals_are_refused(): void
    {
        $this->post(route('admin.entities.store'), $this->payload(['tenant_mode' => 'none', 'tenant_id' => $this->tenantId()]))
            ->assertSessionHasErrors(['is_office_enabled', 'is_counter_enabled']);

        $this->post(route('admin.entities.store'), $this->payload([
            'tenant_mode' => 'none',
            'is_office_enabled' => false,
            'is_counter_enabled' => false,
        ]))->assertRedirect(route('admin.entities.index'));

        $this->assertNull(Entity::where('slug', 'cubarral')->sole()->tenant_id);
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
