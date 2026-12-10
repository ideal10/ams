<?php

namespace Tests\Admin\Unit;

use App\Models\Entity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Financiero and AMS links are built from the entity's subdomain and the
 * environment, never stored.
 */
class EntityUrlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.financiero' => ['scheme' => 'https', 'host' => 'ideal-10.test', 'port' => null],
            'tenancy.subdomain_tenancy_domains' => ['webams.test', 'otro.test'],
            'app.url' => 'https://ideal-10.test',
        ]);
    }

    /**
     * Insert a tenant row directly, so no tenant database is provisioned.
     *
     * @param  list<string>  $domains
     */
    private function tenantId(array $domains = []): string
    {
        $id = (string) Str::ulid();
        DB::table('tenants')->insert(['id' => $id, 'name' => $id, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($domains as $domain) {
            DB::table('domains')->insert(['domain' => $domain, 'tenant_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_financiero_url_uses_the_subdomain_and_the_financiero_host(): void
    {
        $entity = Entity::factory()->make(['subdomain' => 'cubarral']);

        $this->assertSame('https://cubarral.ideal-10.test', $entity->financieroUrl());

        config(['services.financiero.scheme' => 'http', 'services.financiero.port' => 80]);
        $this->assertSame('http://cubarral.ideal-10.test', $entity->financieroUrl(), 'the default port is left out');

        config(['services.financiero.port' => '8000']);
        $this->assertSame('http://cubarral.ideal-10.test:8000', $entity->financieroUrl());

        config(['services.financiero.scheme' => 'https', 'services.financiero.port' => '443']);
        $this->assertSame('https://cubarral.ideal-10.test', $entity->financieroUrl());
    }

    public function test_financiero_url_is_null_without_a_subdomain_or_host(): void
    {
        $this->assertNull(Entity::factory()->make(['subdomain' => null])->financieroUrl());

        config(['services.financiero.host' => '']);
        $this->assertNull(Entity::factory()->make(['subdomain' => 'cubarral'])->financieroUrl());
    }

    public function test_ams_urls_use_the_subdomain_on_the_first_tenancy_domain(): void
    {
        $entity = Entity::factory()->create(['subdomain' => 'cubarral', 'tenant_id' => $this->tenantId(['cubarral']), 'is_office_enabled' => true, 'is_counter_enabled' => true]);

        $this->assertSame('https://cubarral.webams.test', $entity->counterUrl());
        $this->assertSame('https://cubarral.webams.test/office', $entity->officeUrl());

        config(['app.url' => 'http://localhost:8080']);
        $this->assertSame('http://cubarral.webams.test:8080/office', $entity->officeUrl());
    }

    public function test_without_a_subdomain_ams_urls_fall_back_to_the_tenant_domain(): void
    {
        $bare = Entity::factory()->create(['tenant_id' => $this->tenantId(['granada']), 'is_counter_enabled' => true]);
        $full = Entity::factory()->create(['tenant_id' => $this->tenantId(['acacias.ejemplo.test']), 'is_counter_enabled' => true]);

        $this->assertSame('https://granada.webams.test', $bare->counterUrl());
        $this->assertSame('https://acacias.ejemplo.test', $full->counterUrl());
    }

    public function test_ams_urls_are_null_when_the_portal_is_not_served(): void
    {
        $tenantId = $this->tenantId(['cubarral']);

        $this->assertNull(Entity::factory()->create(['subdomain' => 'sin-tenant'])->counterUrl());
        $this->assertNull(Entity::factory()->create(['subdomain' => 'cubarral', 'tenant_id' => $tenantId, 'is_counter_enabled' => false, 'is_office_enabled' => true])->counterUrl());

        $inactive = Entity::factory()->inactive()->create(['subdomain' => 'inactiva', 'tenant_id' => $this->tenantId(['inactiva']), 'is_office_enabled' => true]);
        $this->assertNull($inactive->officeUrl());
        $this->assertSame('https://inactiva.ideal-10.test', $inactive->financieroUrl(), 'Financiero does not depend on AMS portals');
    }
}
