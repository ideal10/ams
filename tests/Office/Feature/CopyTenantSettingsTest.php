<?php

namespace Tests\Office\Feature;

use App\Console\Commands\CopyTenantSettings;
use App\Enums\TenantFeature;
use App\Office\Models\EntitySetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Tests\TenantTestCase;

class CopyTenantSettingsTest extends TenantTestCase
{
    /**
     * TenantTestCase seeds a filled settings row; the copy starts from a tenant
     * that has none yet, as right after the tenant migration, and with no
     * settings activity logged.
     */
    protected function setUp(): void
    {
        parent::setUp();

        EntitySetting::query()->delete();
        Activity::query()->where('log_name', 'settings')->delete();
    }

    private function central()
    {
        return $this->tenant->getConnection();
    }

    /**
     * A tenant row whose values differ from the central row, as one written
     * before saves were copied to both. Saved quietly, so it is not copied.
     */
    private function createLocalSettings(array $values): void
    {
        (new EntitySetting($values))->saveQuietly();
    }

    private function fillCentralTenant(array $values = []): void
    {
        $this->central()->table('tenants')->where('id', $this->tenant->id)->update([
            'department' => 'Meta',
            'entity' => 'Municipio de Prueba',
            'identification_number' => '800123456',
            'identification_type' => 'NIT',
            'slogan' => 'Progreso',
            'address' => 'Calle 1',
            'email' => 'alcaldia@example.com',
            'website' => 'https://example.com',
            'phone_number' => '3000000',
            'bank_account' => '12345',
            'payroll_operator' => 'SOI',
            'persuasive_invoice_template' => 'coded_header',
            ...$values,
        ]);
    }

    private function createCentralPayment(array $values = []): int
    {
        return $this->central()->table('electronic_payment_settings')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'type' => 'ecollect',
            'is_active' => true,
            'settings' => json_encode(['test_mode' => true, 'sc_code' => 'abc']),
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
            ...$values,
        ]);
    }

    private function runCommand(array $options = []): int
    {
        $exitCode = $this->artisan('tenants:copy-settings', ['--tenant' => [$this->tenant->id], ...$options])->run();

        tenancy()->initialize($this->tenant);

        return $exitCode;
    }

    public function test_it_copies_the_central_columns_into_the_entity_settings(): void
    {
        $this->fillCentralTenant();

        $this->assertSame(0, $this->runCommand());

        $settings = EntitySetting::stored();

        foreach (CopyTenantSettings::SETTING_COLUMNS as $column) {
            $this->assertNotNull($settings->{$column}, $column);
        }

        $this->assertSame('Municipio de Prueba', $settings->entity);
        $this->assertSame('12345', $settings->bank_account);
        $this->assertSame('SOI', $settings->payroll_operator);
    }

    public function test_it_copies_payment_settings_keeping_ids_timestamps_and_soft_deletes(): void
    {
        $active = $this->createCentralPayment();
        $deleted = $this->createCentralPayment(['type' => 'wompi', 'deleted_at' => '2026-03-04 05:06:07']);
        $otherTenant = $this->createCentralPayment(['tenant_id' => (string) Str::ulid()]);

        $this->assertSame(0, $this->runCommand());

        $rows = DB::table('electronic_payment_settings')->orderBy('id')->get();

        $this->assertSame([$active, $deleted], $rows->pluck('id')->all());
        $this->assertNotContains($otherTenant, $rows->pluck('id')->all());
        $this->assertSame('ecollect', $rows[0]->type);
        $this->assertSame('2026-01-02 03:04:05', $rows[0]->created_at);
        $this->assertSame('abc', json_decode($rows[0]->settings, true)['sc_code']);
        $this->assertNull($rows[0]->deleted_at);
        $this->assertSame('2026-03-04 05:06:07', $rows[1]->deleted_at);
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->fillCentralTenant();
        $this->createCentralPayment();

        $this->runCommand();
        $before = [EntitySetting::stored()->updated_at, DB::table('electronic_payment_settings')->get()->all()];
        $activities = Activity::count();

        $this->assertSame(0, $this->runCommand());

        $this->assertEquals($before, [EntitySetting::stored()->updated_at, DB::table('electronic_payment_settings')->get()->all()]);
        $this->assertSame($activities, Activity::count());
        $this->assertSame(1, EntitySetting::count());
    }

    public function test_it_keeps_values_staff_already_set_unless_forced(): void
    {
        $this->fillCentralTenant();
        $id = $this->createCentralPayment();
        $this->createLocalSettings(['bank_account' => 'local-account']);
        DB::table('electronic_payment_settings')->insert([
            'id' => $id, 'type' => 'wompi', 'is_active' => false, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->runCommand();

        $this->assertSame('local-account', EntitySetting::stored()->bank_account);
        $this->assertSame('Municipio de Prueba', EntitySetting::stored()->entity);
        $this->assertSame('wompi', DB::table('electronic_payment_settings')->where('id', $id)->value('type'));

        $this->runCommand(['--force' => true]);

        $this->assertSame('12345', EntitySetting::stored()->bank_account);
        $this->assertSame('ecollect', DB::table('electronic_payment_settings')->where('id', $id)->value('type'));
    }

    public function test_blank_central_values_never_overwrite_local_ones(): void
    {
        $this->fillCentralTenant(['slogan' => null, 'address' => '']);
        $this->createLocalSettings(['slogan' => 'Local', 'address' => 'Local 1']);

        $this->runCommand(['--force' => true]);

        $this->assertSame('Local', EntitySetting::stored()->slogan);
        $this->assertSame('Local 1', EntitySetting::stored()->address);
    }

    public function test_it_records_one_system_activity_per_copy_instead_of_field_changes(): void
    {
        $this->fillCentralTenant();

        $this->runCommand();

        $activities = Activity::query()->where('log_name', 'settings')->get();

        $this->assertCount(1, $activities);
        $this->assertSame('imported', $activities->first()->event);
        $this->assertContains('bank_account', $activities->first()->properties['copied']);
    }

    public function test_inactive_tenants_are_copied_by_default(): void
    {
        $this->fillCentralTenant();
        $this->central()->table('tenants')->where('id', $this->tenant->id)->update(['is_active' => false]);

        $this->assertSame(0, $this->artisan('tenants:copy-settings')->run());
        tenancy()->initialize($this->tenant);

        $this->assertSame('Municipio de Prueba', EntitySetting::stored()->entity);
    }

    public function test_the_all_option_no_longer_exists(): void
    {
        $this->assertFalse($this->app->make(CopyTenantSettings::class)->getDefinition()->hasOption('all'));
    }

    public function test_it_exits_with_failure_when_a_tenant_cannot_be_copied(): void
    {
        $missing = (string) Str::ulid();
        $this->central()->table('tenants')->insert(['id' => $missing, 'name' => 'Sin base de datos', 'is_active' => true]);
        $this->fillCentralTenant();

        $exitCode = $this->artisan('tenants:copy-settings', ['--tenant' => [$missing, $this->tenant->id]])->run();
        tenancy()->initialize($this->tenant);

        $this->assertSame(1, $exitCode);
        $this->assertSame('Municipio de Prueba', EntitySetting::stored()->entity);

        $this->central()->table('tenants')->where('id', $missing)->delete();
    }

    public function test_it_warns_about_payment_settings_without_a_tenant(): void
    {
        $orphan = $this->createCentralPayment(['tenant_id' => null]);

        $this->artisan('tenants:copy-settings', ['--tenant' => [$this->tenant->id]])
            ->expectsOutputToContain("#{$orphan}")
            ->assertSuccessful();

        tenancy()->initialize($this->tenant);
        $this->assertSame(0, DB::table('electronic_payment_settings')->count());
    }

    public function test_turning_tenant_settings_on_copies_the_settings_first(): void
    {
        $this->fillCentralTenant();
        $id = $this->createCentralPayment();

        $this->artisan('tenants:feature', ['feature' => TenantFeature::TenantSettings->value, '--tenant' => [$this->tenant->id], '--on' => true])->assertExitCode(0);
        tenancy()->initialize($this->tenant);

        $this->assertTrue(TenantFeature::TenantSettings->active($this->tenant));
        $this->assertSame('12345', EntitySetting::stored()->bank_account);
        $this->assertSame('12345', EntitySetting::current()->bank_account);
        $this->assertTrue(DB::table('electronic_payment_settings')->where('id', $id)->exists());
    }
}
