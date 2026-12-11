<?php

namespace Tests\Admin\Feature;

use App\Enums\OfficeModule;
use App\Enums\Portal;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\TestCase;

class ProvisionTenantEntityTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $provisionedTenantIds = [];

    protected function tearDown(): void
    {
        foreach ($this->provisionedTenantIds as $tenantId) {
            Tenant::find($tenantId)?->delete();
        }

        parent::tearDown();
    }

    /**
     * Insert a tenant row directly, so no tenant database is provisioned.
     *
     * @param  list<string>  $domains
     */
    private function tenant(string $name, array $domains = [], bool $isActive = true): Tenant
    {
        $id = (string) Str::ulid();
        DB::table('tenants')->insert(['id' => $id, 'name' => $name, 'is_active' => $isActive, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($domains as $domain) {
            DB::table('domains')->insert(['domain' => $domain, 'tenant_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Tenant::findOrFail($id);
    }

    public function test_a_tenant_gets_an_entity_with_every_portal_and_module_enabled(): void
    {
        $tenant = $this->tenant('Alcaldía de Cubarral', ['cubarral']);

        $entity = $tenant->provisionEntity();

        $this->assertSame($tenant->id, $entity->tenant_id);
        $this->assertSame('Alcaldía de Cubarral', $entity->name);
        $this->assertSame('cubarral', $entity->slug);
        $this->assertTrue($entity->is_active);
        $this->assertTrue($entity->is_office_enabled);
        $this->assertTrue($entity->is_counter_enabled);

        foreach (OfficeModule::cases() as $module) {
            $this->assertTrue(Feature::for($entity)->active($module->featureName()), "Module {$module->value} starts off.");
        }
    }

    public function test_provisioning_again_keeps_the_existing_entity(): void
    {
        $tenant = $this->tenant('Existente', ['existente']);
        $existing = Entity::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Nombre editado']);

        $this->assertTrue($tenant->provisionEntity()->is($existing));
        $this->assertSame(1, Entity::count());
    }

    public function test_slugs_fall_back_to_the_name_and_stay_unique(): void
    {
        Entity::factory()->create(['slug' => 'acacias']);

        $this->assertSame('acacias-2', $this->tenant('Uno', ['acacias.example.test'])->provisionEntity()->slug);
        $this->assertSame('alcaldia-de-granada', $this->tenant('Alcaldía de Granada')->provisionEntity()->slug);
    }

    public function test_the_entity_takes_the_first_free_subdomain_label(): void
    {
        Entity::factory()->create(['subdomain' => 'tomado']);

        $this->assertSame('cubarral', $this->tenant('Uno', ['cubarral', 'otro'])->provisionEntity()->subdomain);
        $this->assertSame('acacias', $this->tenant('Dos', ['acacias.example.test'])->provisionEntity()->subdomain);
        $this->assertNull($this->tenant('Tres', ['tomado'])->provisionEntity()->subdomain);
        $this->assertNull($this->tenant('Cuatro', ['no_es_dns'])->provisionEntity()->subdomain);
        $this->assertNull($this->tenant('Cinco')->provisionEntity()->subdomain);
    }

    public function test_an_inactive_tenant_gets_an_inactive_entity(): void
    {
        $this->assertFalse($this->tenant('Inactiva', ['inactiva'], isActive: false)->provisionEntity()->is_active);
    }

    public function test_creating_a_tenant_in_admin_provisions_its_entity(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->post(route('admin.tenants.store'), [
            'name' => 'Alcaldía Nueva',
            'entity' => 'Municipio',
            'department' => 'Meta',
            'identification_number' => '800000000-1',
            'slogan' => 'Slogan',
            'address' => 'Calle 1',
            'email' => 'tenant@example.test',
            'website' => 'https://example.test',
            'domains' => [['domain' => 'nueva']],
        ])->assertRedirect(route('admin.tenants.index'));

        $tenant = Tenant::where('name', 'Alcaldía Nueva')->firstOrFail();
        $this->provisionedTenantIds[] = $tenant->id;

        $entity = $tenant->entityRecord;
        $this->assertSame('nueva', $entity?->slug);
        $this->assertTrue($entity->isPortalEnabled(Portal::Office));
        $this->assertTrue($entity->isPortalEnabled(Portal::Counter));
    }
}
