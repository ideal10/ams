<?php

namespace Tests\Site\Feature;

use App\Models\Entity;
use App\Models\EntityLevel;
use App\Site\Models\EntityLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Site\Concerns\RendersWithSsr;
use Tests\TestCase;

/** The public entity directory (/entidades). */
class EntityDirectoryTest extends TestCase
{
    use RefreshDatabase, RendersWithSsr;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.financiero' => ['scheme' => 'https', 'host' => 'ideal-10.test', 'port' => null],
            'tenancy.subdomain_tenancy_domains' => ['webams.test'],
            'app.url' => 'https://ideal-10.test',
        ]);
    }

    /**
     * Insert a tenant row directly, so no tenant database is provisioned.
     */
    private function tenantId(): string
    {
        $id = (string) Str::ulid();
        DB::table('tenants')->insert(['id' => $id, 'name' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_only_active_listed_entities_are_shown_with_their_accesses_and_links(): void
    {
        $level = EntityLevel::factory()->create(['name' => 'Municipio']);
        $cubarral = Entity::factory()->listed()->create([
            'name' => 'Alcaldía de Cubarral',
            'subdomain' => 'cubarral',
            'entity_level_id' => $level->id,
            'tenant_id' => $this->tenantId(),
            'is_counter_enabled' => true,
            'is_office_enabled' => true,
        ]);
        EntityLink::factory()->for($cubarral)->create(['name' => 'Sitio web', 'href' => 'https://cubarral.gov.co/inicio']);
        Entity::factory()->listed()->create(['name' => 'Concejo de Acacías']);
        Entity::factory()->create(['name' => 'No listada']);
        Entity::factory()->listed()->inactive()->create(['name' => 'Inactiva']);

        $this->get(route('site.entities.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Entities')
                ->has('entities', 2)
                ->where('entities.0.name', 'Alcaldía de Cubarral')
                ->where('entities.0.level', 'Municipio')
                ->where('entities.0.initials', 'AC')
                ->where('entities.0.counter', 'https://cubarral.webams.test')
                ->where('entities.0.office', 'https://cubarral.webams.test/office')
                ->where('entities.0.financiero', 'https://cubarral.ideal-10.test')
                ->where('entities.0.links', [['id' => EntityLink::sole()->id, 'name' => 'Sitio web', 'href' => 'https://cubarral.gov.co/inicio', 'host' => 'cubarral.gov.co']])
                ->where('entities.0.search', 'alcaldia de cubarral municipio sitio web')
                ->where('entities.1.name', 'Concejo de Acacías')
                ->where('entities.1.counter', null)
                ->where('entities.1.office', null)
                ->where('entities.1.financiero', null)
            );
    }

    public function test_portals_that_are_off_have_no_button(): void
    {
        Entity::factory()->listed()->create([
            'subdomain' => 'granada',
            'tenant_id' => $this->tenantId(),
            'is_counter_enabled' => true,
            'is_office_enabled' => false,
        ]);

        $this->get(route('site.entities.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('entities.0.counter', 'https://granada.webams.test')
                ->where('entities.0.office', null)
            );
    }

    public function test_the_page_arrives_server_rendered(): void
    {
        Entity::factory()->listed()->create([
            'name' => 'Alcaldía de Cubarral',
            'subdomain' => 'cubarral',
            'tenant_id' => $this->tenantId(),
            'is_counter_enabled' => true,
            'is_office_enabled' => true,
        ]);

        $this->get('/entidades')
            ->assertOk()
            ->assertSee('data-server-rendered="true"', false)
            ->assertSee('<title data-inertia>Entidades - IDEAL.10</title>', false)
            ->assertSee('Alcaldía de Cubarral')
            ->assertSee('Pagos y consultas')
            ->assertSee('Acceso funcionarios')
            ->assertSee('https://cubarral.webams.test/office', false);
    }
}
