<?php

namespace Tests\Admin\Feature;

use App\Jobs\SeedEntitySettings;
use App\Models\AdminUser;
use App\Models\Tenant;
use App\Office\Models\EntitySetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantEntitySettingsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tenantIds = [];

    protected function tearDown(): void
    {
        foreach ($this->tenantIds as $tenantId) {
            Tenant::find($tenantId)?->delete();
        }

        parent::tearDown();
    }

    private function makeTenant(string $name = 'Alcaldía de Prueba'): Tenant
    {
        $id = (string) Str::ulid();
        $this->tenantIds[] = $id;

        return Tenant::create(['id' => $id, 'name' => $name]);
    }

    public function test_a_new_tenant_database_gets_one_settings_row_with_the_name_as_legal_name(): void
    {
        $tenant = $this->makeTenant('Alcaldía de Prueba');

        $settings = $tenant->run(fn () => EntitySetting::all());

        $this->assertCount(1, $settings);
        $this->assertSame('Alcaldía de Prueba', $settings->first()->entity);
        $this->assertNull($settings->first()->bank_account);
    }

    public function test_the_row_is_not_seeded_twice(): void
    {
        $tenant = $this->makeTenant();

        (new SeedEntitySettings($tenant))->handle();

        $this->assertSame(1, $tenant->run(fn () => EntitySetting::count()));
    }

    public function test_creating_a_tenant_in_admin_ignores_the_moved_fields(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');

        $this->post(route('admin.tenants.store'), [
            'name' => 'Alcaldía Nueva',
            'domains' => [['domain' => 'nueva-settings']],
            'entity' => 'Nombre legal que Admin ya no edita',
            'bank_account' => '999',
            'department' => 'Meta',
        ])->assertRedirect(route('admin.tenants.index'));

        $tenant = Tenant::where('name', 'Alcaldía Nueva')->firstOrFail();
        $this->tenantIds[] = $tenant->id;

        $settings = $tenant->run(fn () => EntitySetting::sole());

        $this->assertSame('Alcaldía Nueva', $settings->entity);
        $this->assertNull($settings->bank_account);
        $this->assertNull($settings->department);
        $this->assertNull(Tenant::find($tenant->id)->bank_account);
    }

    public function test_updating_a_tenant_in_admin_leaves_the_entity_settings_alone(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $tenant = $this->makeTenant();
        $tenant->run(fn () => EntitySetting::current()->update(['bank_account' => '12345']));

        $this->put(route('admin.tenants.update', $tenant), [
            'name' => 'Nombre nuevo',
            'domains' => [],
            'bank_account' => '999',
        ])->assertRedirect(route('admin.tenants.index'));

        $this->assertSame('Nombre nuevo', Tenant::find($tenant->id)->name);
        $this->assertSame('12345', $tenant->run(fn () => EntitySetting::current()->bank_account));
    }

    public function test_the_tenant_list_searches_by_name_and_domain(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $found = $this->makeTenant('Municipio Encontrado');
        $found->domains()->create(['domain' => 'encontrado']);
        $other = $this->makeTenant('Otro');

        $this->get(route('admin.tenants.index', ['search' => 'Encontrado']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('tenants.data', 1)->where('tenants.data.0.id', $found->id));

        $this->assertNotSame($found->id, $other->id);
    }
}
