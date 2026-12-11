<?php

namespace Tests\Admin\Feature;

use App\Enums\TenantFeature;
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

    /**
     * What Admin's tenant form asks for while it edits the business data.
     *
     * @var array<string, string>
     */
    private const BUSINESS_DATA = [
        'entity' => 'Municipio de Prueba',
        'department' => 'Meta',
        'identification_number' => '800000000-1',
        'slogan' => 'Progreso',
        'address' => 'Calle 1',
        'email' => 'alcaldia@example.test',
        'website' => 'https://example.test',
    ];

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

    public function test_creating_a_tenant_in_admin_copies_its_business_data_into_the_tenant_row(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->post(route('admin.tenants.store'), [
            'name' => 'Alcaldía Nueva',
            'domains' => [['domain' => 'nueva-settings']],
            ...self::BUSINESS_DATA,
        ])->assertRedirect(route('admin.tenants.index'));

        $tenant = Tenant::where('name', 'Alcaldía Nueva')->firstOrFail();
        $this->tenantIds[] = $tenant->id;

        $settings = $tenant->run(fn () => EntitySetting::sole());

        foreach (self::BUSINESS_DATA as $column => $value) {
            $this->assertSame($value, $settings->{$column}, $column);
            $this->assertSame($value, $tenant->{$column}, $column);
        }
    }

    public function test_updating_a_tenant_in_admin_copies_its_business_data_into_the_tenant_row(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
        $tenant = $this->makeTenant();

        $this->put(route('admin.tenants.update', $tenant), [
            'name' => 'Nombre nuevo',
            'domains' => [],
            ...self::BUSINESS_DATA,
            'slogan' => 'Nuevo lema',
        ])->assertRedirect(route('admin.tenants.index'));

        $this->assertSame('Nuevo lema', Tenant::find($tenant->id)->slogan);
        $this->assertSame('Nuevo lema', $tenant->run(fn () => EntitySetting::stored()->slogan));
    }

    public function test_admin_leaves_the_business_data_alone_once_tenant_settings_is_on(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $tenant = $this->makeTenant();
        TenantFeature::TenantSettings->activate($tenant);
        $tenant->run(fn () => EntitySetting::write(['slogan' => 'Desde Office']));

        $this->put(route('admin.tenants.update', $tenant), [
            'name' => 'Nombre nuevo',
            'domains' => [],
            'slogan' => 'Desde Admin',
        ])->assertRedirect(route('admin.tenants.index'))->assertSessionHasNoErrors();

        $this->assertSame('Nombre nuevo', Tenant::find($tenant->id)->name);
        $this->assertSame('Desde Office', $tenant->run(fn () => EntitySetting::stored()->slogan));
        $this->assertSame('Desde Office', Tenant::find($tenant->id)->slogan);
    }

    public function test_the_edit_page_says_whether_it_edits_the_business_data(): void
    {
        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $tenant = $this->makeTenant();

        $this->get(route('admin.tenants.edit', $tenant))
            ->assertInertia(fn ($page) => $page->where('managesEntitySettings', true));

        TenantFeature::TenantSettings->activate($tenant);

        $this->get(route('admin.tenants.edit', $tenant))
            ->assertInertia(fn ($page) => $page->where('managesEntitySettings', false));
    }

    public function test_the_tenant_list_searches_by_name_and_domain(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');
        $found = $this->makeTenant('Municipio Encontrado');
        $found->domains()->create(['domain' => 'encontrado']);
        $other = $this->makeTenant('Otro');

        $this->get(route('admin.tenants.index', ['search' => 'Encontrado']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('tenants.data', 1)->where('tenants.data.0.id', $found->id));

        $this->assertNotSame($found->id, $other->id);
    }
}
