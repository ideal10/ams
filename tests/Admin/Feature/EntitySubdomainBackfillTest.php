<?php

namespace Tests\Admin\Feature;

use App\Models\Entity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The site-content migration gives entities with a tenant the subdomain their
 * AMS host already uses.
 */
class EntitySubdomainBackfillTest extends TestCase
{
    use RefreshDatabase;

    private function backfill(): void
    {
        $migration = require database_path('migrations/2026_12_06_080000_create_site_content_tables.php');

        (fn () => $this->backfillTenantSubdomains())->call($migration);
    }

    /**
     * Insert a tenant row directly, so no tenant database is provisioned.
     *
     * @param  list<string>  $domains
     */
    private function entityWithTenant(array $domains, ?string $subdomain = null): Entity
    {
        $id = (string) Str::ulid();
        DB::table('tenants')->insert(['id' => $id, 'name' => $id, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($domains as $domain) {
            DB::table('domains')->insert(['domain' => $domain, 'tenant_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Entity::factory()->create(['tenant_id' => $id, 'subdomain' => $subdomain]);
    }

    public function test_entities_with_a_tenant_take_its_first_domain_label(): void
    {
        $bare = $this->entityWithTenant(['cubarral', 'cubarral-viejo']);
        $full = $this->entityWithTenant(['Granada.webams.test']);
        $kept = $this->entityWithTenant(['nuevo'], 'propio');
        $invalid = $this->entityWithTenant(['no_es_dns']);
        $none = $this->entityWithTenant([]);
        $directoryOnly = Entity::factory()->create();

        $this->backfill();

        $this->assertSame('cubarral', $bare->fresh()->subdomain);
        $this->assertSame('granada', $full->fresh()->subdomain);
        $this->assertSame('propio', $kept->fresh()->subdomain);
        $this->assertNull($invalid->fresh()->subdomain);
        $this->assertNull($none->fresh()->subdomain);
        $this->assertNull($directoryOnly->fresh()->subdomain);
    }

    public function test_a_label_another_entity_already_uses_is_left_empty(): void
    {
        Entity::factory()->create(['subdomain' => 'cubarral']);
        $entity = $this->entityWithTenant(['cubarral']);

        $this->backfill();

        $this->assertNull($entity->fresh()->subdomain);
    }
}
