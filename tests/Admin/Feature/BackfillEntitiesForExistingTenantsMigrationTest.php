<?php

namespace Tests\Admin\Feature;

use App\Enums\OfficeModule;
use App\Models\Entity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\TestCase;

class BackfillEntitiesForExistingTenantsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_06_074010_backfill_entities_for_existing_tenants.php');
    }

    /**
     * Insert a tenant row directly, so no tenant database is provisioned.
     *
     * @param  list<string>  $domains
     */
    private function tenant(string $name, array $domains = [], bool $isActive = true): string
    {
        $id = (string) Str::ulid();

        DB::table('tenants')->insert([
            'id' => $id,
            'name' => $name,
            'department' => 'Meta',
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($domains as $domain) {
            DB::table('domains')->insert(['domain' => $domain, 'tenant_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_every_tenant_gets_an_entity_with_every_portal_and_module_enabled(): void
    {
        $tenantId = $this->tenant('Alcaldía de Cubarral', ['cubarral', 'cubarral-old']);

        $this->migration()->up();

        $entity = Entity::where('tenant_id', $tenantId)->sole();
        $this->assertSame('Alcaldía de Cubarral', $entity->name);
        $this->assertSame('cubarral', $entity->slug);
        $this->assertTrue($entity->is_active);
        $this->assertTrue($entity->is_office_enabled);
        $this->assertTrue($entity->is_counter_enabled);

        foreach (OfficeModule::cases() as $module) {
            $this->assertTrue(Feature::for($entity)->active($module->featureName()), "Module {$module->value} starts off.");
        }
    }

    public function test_slugs_fall_back_to_the_name_and_stay_unique(): void
    {
        $withoutDomain = $this->tenant('Alcaldía de Granada');
        $first = $this->tenant('Uno', ['acacias']);
        $second = $this->tenant('Dos', ['acacias.example.test']);

        $this->migration()->up();

        $this->assertSame('alcaldia-de-granada', Entity::where('tenant_id', $withoutDomain)->value('slug'));
        $this->assertSame('acacias', Entity::where('tenant_id', $first)->value('slug'));
        $this->assertSame('acacias-2', Entity::where('tenant_id', $second)->value('slug'));
    }

    public function test_inactive_tenants_get_inactive_entities(): void
    {
        $tenantId = $this->tenant('Inactiva', ['inactiva'], isActive: false);

        $this->migration()->up();

        $this->assertFalse(Entity::where('tenant_id', $tenantId)->sole()->is_active);
    }

    public function test_running_again_only_fills_tenants_without_an_entity(): void
    {
        $existing = $this->tenant('Existente', ['existente']);
        Entity::factory()->create(['tenant_id' => $existing, 'name' => 'Nombre editado', 'slug' => 'editado']);
        $missing = $this->tenant('Nueva', ['nueva']);

        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertSame(2, Entity::count());
        $this->assertSame('Nombre editado', Entity::where('tenant_id', $existing)->value('name'));
        $this->assertSame(1, Entity::where('tenant_id', $missing)->count());
    }
}
