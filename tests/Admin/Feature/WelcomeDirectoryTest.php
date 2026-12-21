<?php

namespace Tests\Admin\Feature;

use App\Models\Entity;
use App\Models\EntityLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Admin\Concerns\BootsWithTheSiteDark;
use Tests\TestCase;

/**
 * main's AMS welcome page, which the admin domains keep at `/` while the
 * Site is dark (no APP_SITE_DOMAINS).
 */
class WelcomeDirectoryTest extends TestCase
{
    use BootsWithTheSiteDark;
    use RefreshDatabase;

    /**
     * Insert a tenant row and its domain directly, so no tenant database is provisioned.
     */
    private function tenantId(string $domain): string
    {
        $id = (string) Str::ulid();
        DB::table('tenants')->insert(['id' => $id, 'name' => $domain, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('domains')->insert(['domain' => $domain, 'tenant_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_the_directory_lists_active_entities_with_their_enabled_portals(): void
    {
        $level = EntityLevel::factory()->create(['name' => 'Municipio']);
        $parent = Entity::factory()->create(['name' => 'Gobernación del Meta']);
        Entity::factory()->create([
            'name' => 'Alcaldía de Cubarral',
            'slug' => 'cubarral',
            'tenant_id' => $this->tenantId('cubarral'),
            'parent_id' => $parent->id,
            'entity_level_id' => $level->id,
            'is_office_enabled' => true,
            'is_counter_enabled' => true,
            'branding' => ['logo' => 'https://example.test/logo.png'],
        ]);
        Entity::factory()->create(['name' => 'Alcaldía de Granada', 'slug' => 'granada', 'tenant_id' => $this->tenantId('granada'), 'is_counter_enabled' => true]);
        Entity::factory()->inactive()->create(['name' => 'Inactiva']);

        $this->get('http://localhost/')
            ->assertOk()
            ->assertViewIs('welcome')
            ->assertInertia(fn ($page) => $page
                ->component('Welcome')
                ->has('entities', 3)
                ->where('entities.0.name', 'Alcaldía de Cubarral')
                ->where('entities.0.logo', 'https://example.test/logo.png')
                ->where('entities.0.description', 'Municipio · Gobernación del Meta')
                ->where('entities.0.counter_href', 'http://cubarral.localhost')
                ->where('entities.0.office_href', 'http://cubarral.localhost/office')
                ->where('entities.1.name', 'Alcaldía de Granada')
                ->where('entities.1.office_href', null)
                ->where('entities.2.name', 'Gobernación del Meta')
                ->where('entities.2.counter_href', null)
                ->where('entities.2.office_href', null)
            );

        $this->assertFalse(tenancy()->initialized);
    }

    public function test_an_inactive_entity_with_a_tenant_is_not_listed(): void
    {
        Entity::factory()->inactive()->create(['tenant_id' => $this->tenantId('cerrada'), 'is_counter_enabled' => true]);

        $this->get('http://localhost/')->assertInertia(fn ($page) => $page->has('entities', 0));
    }

    public function test_an_inertia_visit_from_the_admin_bundle_reloads_the_page_in_full(): void
    {
        $this->get('http://localhost/', ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'http://localhost');
    }
}
