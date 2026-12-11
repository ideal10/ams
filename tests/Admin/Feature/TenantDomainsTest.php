<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Models\Entity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A tenant's name and domains are edited from its entity (the AMS section of
 * the entity form). The entity's subdomain must stay one of the tenant's, so
 * saving the domains re-syncs it.
 */
class TenantDomainsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
    }

    /**
     * Insert a tenant row directly, so no tenant database is provisioned.
     *
     * @param  list<string>  $domains
     */
    private function tenantId(array $domains, string $name = 'Alcaldía'): string
    {
        $id = (string) Str::ulid();
        DB::table('tenants')->insert(['id' => $id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($domains as $domain) {
            DB::table('domains')->insert(['domain' => $domain, 'tenant_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    /**
     * @param  list<string>  $domains
     * @return array<string, mixed>
     */
    private function payload(array $domains, string $name = 'Alcaldía'): array
    {
        return ['name' => $name, 'domains' => array_map(fn (string $domain): array => ['domain' => $domain], $domains)];
    }

    /**
     * @return list<string>
     */
    private function domains(string $tenantId): array
    {
        return DB::table('domains')->where('tenant_id', $tenantId)->orderBy('domain')->pluck('domain')->all();
    }

    public function test_saving_makes_the_domains_match_and_returns_to_the_entity(): void
    {
        $tenantId = $this->tenantId(['cubarral', 'viejo']);
        $entity = Entity::factory()->create(['tenant_id' => $tenantId, 'subdomain' => 'cubarral']);

        $this->put(route('admin.tenants.update', $tenantId), $this->payload([' Cubarral ', 'cubarral.webams.co'], 'Tenant nuevo'))
            ->assertRedirect(route('admin.entities.edit', $entity))
            ->assertSessionHas('admin.status', 'Tenant actualizado.');

        $this->assertSame(['cubarral', 'cubarral.webams.co'], $this->domains($tenantId));
        $this->assertSame('Tenant nuevo', DB::table('tenants')->where('id', $tenantId)->value('name'));
        $this->assertSame('cubarral', $entity->fresh()->subdomain, 'a subdomain still among the domains stays');
    }

    public function test_removing_the_entity_subdomain_switches_it_to_the_first_free_one(): void
    {
        $tenantId = $this->tenantId(['cubarral']);
        $entity = Entity::factory()->create(['tenant_id' => $tenantId, 'subdomain' => 'cubarral']);
        Entity::factory()->create(['subdomain' => 'tomado']);

        $this->put(route('admin.tenants.update', $tenantId), $this->payload(['tomado', 'cubarral-meta.webams.co']))->assertSessionHasNoErrors();

        $this->assertSame('cubarral-meta', $entity->fresh()->subdomain);
    }

    public function test_without_a_free_subdomain_the_entity_is_left_without_one(): void
    {
        $tenantId = $this->tenantId(['cubarral']);
        $entity = Entity::factory()->create(['tenant_id' => $tenantId, 'subdomain' => 'cubarral']);
        Entity::factory()->create(['subdomain' => 'tomado']);

        $this->put(route('admin.tenants.update', $tenantId), $this->payload(['tomado.webams.co']))->assertSessionHasNoErrors();

        $this->assertNull($entity->fresh()->subdomain);
    }

    public function test_an_entity_without_a_subdomain_gets_the_new_one(): void
    {
        $tenantId = $this->tenantId(['no_es_dns']);
        $entity = Entity::factory()->create(['tenant_id' => $tenantId, 'subdomain' => null]);

        $this->put(route('admin.tenants.update', $tenantId), $this->payload(['granada']))->assertSessionHasNoErrors();

        $this->assertSame('granada', $entity->fresh()->subdomain);
    }

    public function test_domains_are_validated(): void
    {
        $tenantId = $this->tenantId(['cubarral']);
        $this->tenantId(['ajeno']);

        $this->put(route('admin.tenants.update', $tenantId), $this->payload([]))->assertSessionHasErrors('domains');
        $this->put(route('admin.tenants.update', $tenantId), $this->payload(['ajeno']))->assertSessionHasErrors(['domains.0.domain' => 'Ese dominio ya es de otro tenant.']);
        $this->put(route('admin.tenants.update', $tenantId), $this->payload(['con espacio']))->assertSessionHasErrors('domains.0.domain');
        $this->put(route('admin.tenants.update', $tenantId), $this->payload(['-guion']))->assertSessionHasErrors('domains.0.domain');
        $this->put(route('admin.tenants.update', $tenantId), $this->payload(['dos', 'dos']))->assertSessionHasErrors('domains.0.domain');
        $this->put(route('admin.tenants.update', $tenantId), ['name' => '', 'domains' => [['domain' => 'cubarral']]])->assertSessionHasErrors('name');

        $this->assertSame(['cubarral'], $this->domains($tenantId));
    }

    public function test_editing_a_tenant_needs_the_entities_update_permission(): void
    {
        $tenantId = $this->tenantId(['cubarral']);

        $this->actingAs(AdminUser::factory()->withPermissions('entities.view')->create(), 'admin')
            ->putJson(route('admin.tenants.update', $tenantId), $this->payload(['otro']))
            ->assertForbidden();

        $this->assertSame(['cubarral'], $this->domains($tenantId));
    }
}
