<?php

namespace Tests\Admin\Feature;

use App\Enums\TenantFeature;
use App\Enums\TenantFeatureSwitchOutcome;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\Tenant;
use App\Services\TenantFeatureSwitcher;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Console\Output\OutputInterface;
use Tests\TestCase;

/**
 * Entidades → Tenants and Sistema → Funcionalidades: the tenants list with
 * their features, the tenant × feature matrix, and saving switches through
 * `TenantFeatureSwitcher` (shared with `tenants:feature`).
 */
class TenantFeaturesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Insert a tenant row directly, so no tenant database is provisioned.
     *
     * @param  list<string>  $domains
     */
    private function tenant(string $name, array $domains = []): Tenant
    {
        $id = (string) Str::ulid();
        DB::table('tenants')->insert(['id' => $id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        foreach ($domains as $domain) {
            DB::table('domains')->insert(['domain' => $domain, 'tenant_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Tenant::findOrFail($id);
    }

    /**
     * Replaces `tenants:copy-settings` with a stand-in that records the
     * tenants it copied and succeeds or fails as told.
     *
     * @param  list<string>  $copied
     */
    private function fakeSettingsCopy(bool $succeeds, array &$copied): void
    {
        $record = function (Tenant $tenant) use (&$copied, $succeeds): bool {
            $copied[] = $tenant->id;

            return $succeeds;
        };

        $this->app->instance(TenantFeatureSwitcher::class, new class($record) extends TenantFeatureSwitcher
        {
            public function __construct(private Closure $record) {}

            protected function copySettings(Tenant $tenant, ?OutputInterface $output): bool
            {
                return ($this->record)($tenant);
            }
        });
    }

    /**
     * @param  list<array{tenant_id: string, feature: string, on: bool}>  $changes
     */
    private function save(array $changes, string $password = 'password'): TestResponse
    {
        return $this->from(route('admin.tenant-features.index'))
            ->put(route('admin.tenant-features.update'), ['changes' => $changes, 'password' => $password]);
    }

    public function test_the_sidebar_shows_tenants_and_features_to_who_may_open_them(): void
    {
        $labels = fn (AdminUser $user): array => collect($this->actingAs($user, 'admin')->get(route('admin.dashboard'))->inertiaProps('adminNav.groups'))
            ->pluck('items')->flatten(1)->pluck('label')->all();

        $super = $labels(AdminUser::factory()->superAdmin()->create());
        $this->assertContains('Tenants', $super);
        $this->assertContains('Funcionalidades', $super);

        $entities = $labels(AdminUser::factory()->withPermissions('entities.view')->create());
        $this->assertContains('Tenants', $entities);
        $this->assertNotContains('Funcionalidades', $entities);

        $features = $labels(AdminUser::factory()->withPermissions('tenant-features.view')->create());
        $this->assertNotContains('Tenants', $features);
        $this->assertContains('Funcionalidades', $features);
    }

    public function test_only_the_tenants_item_is_active_on_the_tenants_page(): void
    {
        $this->actingAs(AdminUser::factory()->withPermissions('entities.view')->create(), 'admin')
            ->get(route('admin.tenants.index'))
            ->assertInertia(fn (Assert $page) => $page->where('adminNav.groups.0.items', fn ($items) => collect($items)->where('active', true)->pluck('label')->all() === ['Tenants']));
    }

    public function test_the_tenants_page_lists_each_tenant_with_its_entity_domains_and_features(): void
    {
        config(['admin.command_runner.enabled' => false]);
        $tenant = $this->tenant('Alcaldía de Prueba', ['prueba.ams.test']);
        $this->tenant('Bomberos');
        Entity::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Municipio de Prueba', 'slug' => 'prueba']);
        TenantFeature::TreasuryLedger->activate($tenant);
        TenantFeature::TenantSettings->activate($tenant);

        $this->actingAs(AdminUser::factory()->withPermissions('entities.view')->create(), 'admin')
            ->get(route('admin.tenants.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenants/Index', false)
                ->has('tenants', 2)
                ->where('tenants.0.id', $tenant->id)
                ->where('tenants.0.entity.slug', 'prueba')
                ->where('tenants.0.domains', ['prueba.ams.test'])
                ->where('tenants.0.features', [TenantFeature::TreasuryLedger->value, TenantFeature::TenantSettings->value])
                ->where('tenants.1.name', 'Bomberos')
                ->where('tenants.1.entity', null)
                ->where('tenants.1.features', [])
                ->has('features', count(TenantFeature::cases()))
                ->where('commandRunner', false));
    }

    public function test_the_matrix_lists_every_tenant_and_every_feature(): void
    {
        $tenant = $this->tenant('Alcaldía');
        TenantFeature::PdfDocumentRestyle->activate($tenant);
        config(['features.force_off' => [TenantFeature::CounterRestyle->value]]);

        $this->actingAs(AdminUser::factory()->withPermissions('tenant-features.view')->create(), 'admin')
            ->get(route('admin.tenant-features.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant-features/Index', false)
                ->where('tenants.0.features', [TenantFeature::PdfDocumentRestyle->value])
                ->where('features', fn ($features) => collect($features)->pluck('value')->all() === array_column(TenantFeature::cases(), 'value'))
                ->where('features', fn ($features) => collect($features)->firstWhere('value', 'counter-restyle')['forcedOff'] === true
                    && collect($features)->firstWhere('value', 'tenant-settings')['forcedOff'] === false));
    }

    public function test_saving_applies_every_change_and_logs_it_with_the_user(): void
    {
        $admin = AdminUser::factory()->withPermissions('tenant-features.view', 'tenant-features.update')->create();
        $first = $this->tenant('Primero');
        $second = $this->tenant('Segundo');
        TenantFeature::PdfDocumentRestyle->activate($second);

        $this->actingAs($admin, 'admin');
        $this->save([
            ['tenant_id' => $first->id, 'feature' => 'treasury-ledger', 'on' => true],
            ['tenant_id' => $first->id, 'feature' => 'tenant-settings', 'on' => true],
            ['tenant_id' => $second->id, 'feature' => 'pdf-document-restyle', 'on' => false],
        ])->assertRedirect(route('admin.tenant-features.index'))
            ->assertSessionHas('admin.status', '3 cambios guardados.')
            ->assertSessionMissing('admin.error');

        $this->assertTrue(TenantFeature::TreasuryLedger->active($first));
        $this->assertTrue(TenantFeature::TenantSettings->active($first));
        $this->assertFalse(TenantFeature::PdfDocumentRestyle->active($second));

        $activity = Activity::query()->where('subject_id', $second->id)->sole();
        $this->assertSame('updated', $activity->event);
        $this->assertTrue($activity->causer->is($admin));
        $this->assertSame(['funcionalidad pdf-document-restyle' => 'apagada'], $activity->attribute_changes['attributes']);
        $this->assertSame(['funcionalidad pdf-document-restyle' => 'encendida'], $activity->attribute_changes['old']);
        $this->assertSame(2, Activity::query()->where('subject_id', $first->id)->count());
    }

    public function test_saving_needs_the_password_and_valid_changes(): void
    {
        $tenant = $this->tenant('Alcaldía');
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->save([['tenant_id' => $tenant->id, 'feature' => 'treasury-ledger', 'on' => true]], 'wrong')->assertSessionHasErrors('password');
        $this->save([['tenant_id' => 'nope', 'feature' => 'treasury-ledger', 'on' => true]])->assertSessionHasErrors('changes.0.tenant_id');
        $this->save([['tenant_id' => $tenant->id, 'feature' => 'nope', 'on' => true]])->assertSessionHasErrors('changes.0.feature');
        $this->save([])->assertSessionHasErrors('changes');

        $this->assertFalse(TenantFeature::TreasuryLedger->active($tenant));
    }

    public function test_a_feature_forced_off_is_refused_and_the_rest_saved(): void
    {
        config(['features.force_off' => [TenantFeature::CounterRestyle->value]]);
        $tenant = $this->tenant('Alcaldía');
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->save([
            ['tenant_id' => $tenant->id, 'feature' => 'counter-restyle', 'on' => true],
            ['tenant_id' => $tenant->id, 'feature' => 'treasury-ledger', 'on' => true],
        ])->assertSessionHas('admin.status', '1 cambio guardado.')
            ->assertSessionHas('admin.error', 'No se aplicó: Alcaldía: counter-restyle — está apagada para todos por FEATURES_FORCE_OFF');

        config(['features.force_off' => []]);
        $this->assertFalse(TenantFeature::CounterRestyle->active($tenant));
        $this->assertTrue(TenantFeature::TreasuryLedger->active($tenant));
    }

    public function test_tenant_settings_copies_the_settings_first_and_stays_off_if_that_fails(): void
    {
        $copied = [];
        $this->fakeSettingsCopy(false, $copied);
        $tenant = $this->tenant('Alcaldía');
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->save([['tenant_id' => $tenant->id, 'feature' => 'tenant-settings', 'on' => true]])
            ->assertSessionMissing('admin.status')
            ->assertSessionHas('admin.error', 'No se aplicó: Alcaldía: tenant-settings — no se pudieron copiar los datos de la entidad, quedó apagada');
        $this->assertSame([$tenant->id], $copied);
        $this->assertFalse(TenantFeature::TenantSettings->active($tenant));

        $copied = [];
        $this->fakeSettingsCopy(true, $copied);

        $this->save([['tenant_id' => $tenant->id, 'feature' => 'tenant-settings', 'on' => true]])->assertSessionHas('admin.status');
        $this->assertSame([$tenant->id], $copied);
        $this->assertTrue(TenantFeature::TenantSettings->active($tenant));

        // Turning it off copies nothing.
        $copied = [];
        $this->save([['tenant_id' => $tenant->id, 'feature' => 'tenant-settings', 'on' => false]])->assertSessionHas('admin.status');
        $this->assertSame([], $copied);
        $this->assertFalse(TenantFeature::TenantSettings->active($tenant));
    }

    public function test_the_matrix_needs_its_permissions(): void
    {
        $tenant = $this->tenant('Alcaldía');
        $change = [['tenant_id' => $tenant->id, 'feature' => 'treasury-ledger', 'on' => true]];

        $this->actingAs(AdminUser::factory()->withPermissions('entities.view')->create(), 'admin');
        $this->get(route('admin.tenant-features.index'))->assertForbidden();
        $this->put(route('admin.tenant-features.update'), ['changes' => $change, 'password' => 'password'])->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions('tenant-features.view')->create(), 'admin');
        $this->get(route('admin.tenant-features.index'))->assertOk();
        $this->put(route('admin.tenant-features.update'), ['changes' => $change, 'password' => 'password'])->assertForbidden();

        $this->assertFalse(TenantFeature::TreasuryLedger->active($tenant));
    }

    public function test_the_switcher_logs_only_real_changes_and_can_store_a_forced_off_feature(): void
    {
        $tenant = $this->tenant('Alcaldía');
        $switcher = app(TenantFeatureSwitcher::class);

        $this->assertSame(TenantFeatureSwitchOutcome::Switched, $switcher->switch(TenantFeature::TreasuryLedger, $tenant, true));
        $this->assertSame(TenantFeatureSwitchOutcome::Switched, $switcher->switch(TenantFeature::TreasuryLedger, $tenant, true));
        $this->assertSame(1, Activity::query()->where('subject_id', $tenant->id)->count());
        $this->assertSame('system', Activity::query()->where('subject_id', $tenant->id)->sole()->properties['source']);

        config(['features.force_off' => [TenantFeature::CounterRestyle->value]]);
        $this->assertSame(TenantFeatureSwitchOutcome::ForcedOff, $switcher->switch(TenantFeature::CounterRestyle, $tenant, true));
        $this->assertSame(TenantFeatureSwitchOutcome::Switched, $switcher->switch(TenantFeature::CounterRestyle, $tenant, true, evenIfForcedOff: true));

        config(['features.force_off' => []]);
        $this->assertTrue(TenantFeature::CounterRestyle->active($tenant));
    }
}
