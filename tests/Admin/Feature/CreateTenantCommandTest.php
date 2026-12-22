<?php

namespace Tests\Admin\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\TestCase;

class CreateTenantCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Creating a tenant would provision a real database.
        Event::fake([TenantCreated::class]);
    }

    public function test_a_slug_is_enough_to_create_a_tenant_with_its_domain(): void
    {
        $this->artisan('tenants:create', ['slug' => 'pruebas-2'])
            ->expectsOutputToContain('Tenant [pruebas-2] created: Entidad de Prueba Pruebas 2')
            ->assertSuccessful();

        $tenant = Tenant::findOrFail('pruebas-2');
        $this->assertSame('Entidad de Prueba Pruebas 2', $tenant->name);
        $this->assertSame('NIT', $tenant->identification_type);
        $this->assertMatchesRegularExpression('/^9\d{8}-\d$/', $tenant->identification_number);
        $this->assertSame(['pruebas-2'], $tenant->domains()->pluck('domain')->all());
        $entity = $tenant->entityRecord()->firstOrFail();
        $this->assertSame('pruebas-2', $entity->slug);
        $this->assertSame('Entidad de Prueba Pruebas 2', $entity->name);
        $this->assertTrue($entity->is_active && $entity->is_office_enabled && $entity->is_counter_enabled);
        Event::assertDispatched(TenantCreated::class);
    }

    public function test_the_name_can_be_given_and_the_nit_is_stable_per_slug(): void
    {
        $this->artisan('tenants:create', ['slug' => 'alcaldia', '--name' => 'Alcaldía de Prueba'])->assertSuccessful();
        $nit = Tenant::findOrFail('alcaldia')->identification_number;
        Tenant::findOrFail('alcaldia')->entityRecord()->delete();
        Tenant::findOrFail('alcaldia')->domains()->delete();
        Tenant::query()->whereKey('alcaldia')->delete();

        $this->artisan('tenants:create', ['slug' => 'alcaldia'])->assertSuccessful();

        $this->assertSame($nit, Tenant::findOrFail('alcaldia')->identification_number);
    }

    public function test_an_existing_slug_is_refused(): void
    {
        $this->artisan('tenants:create', ['slug' => 'repetido'])->assertSuccessful();

        $this->artisan('tenants:create', ['slug' => 'repetido'])
            ->expectsOutputToContain('already exists')
            ->assertFailed();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidSlugs(): array
    {
        return [
            'uppercase' => ['Prueba'],
            'dot' => ['a.b'],
            'leading dash' => ['-prueba'],
            'trailing dash' => ['prueba-'],
            'space' => ['mi prueba'],
        ];
    }

    #[DataProvider('invalidSlugs')]
    public function test_a_slug_that_is_not_a_subdomain_label_is_refused(string $slug): void
    {
        $this->artisan('tenants:create', ['slug' => $slug])->assertFailed();

        $this->assertSame(0, Tenant::count());
    }
}
