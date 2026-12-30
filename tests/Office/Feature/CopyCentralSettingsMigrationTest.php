<?php

namespace Tests\Office\Feature;

use App\Office\Models\EntitySetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

class CopyCentralSettingsMigrationTest extends TenantTestCase
{
    /**
     * TenantTestCase seeds a filled settings row; the migration starts from a
     * tenant that has none yet, as right after the tables are created.
     */
    protected function setUp(): void
    {
        parent::setUp();

        EntitySetting::query()->delete();
    }

    private function central()
    {
        return $this->tenant->getConnection();
    }

    private function migrate(): void
    {
        (require base_path('database/migrations/tenant/2026_12_29_100000_copy_central_settings_into_the_tenant_database.php'))->up();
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

    public function test_it_copies_the_central_columns_into_the_entity_settings(): void
    {
        $this->fillCentralTenant();

        $this->migrate();

        $settings = EntitySetting::stored();

        foreach (EntitySetting::COLUMNS as $column) {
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

        $this->migrate();

        $rows = DB::table('electronic_payment_settings')->orderBy('id')->get();

        $this->assertSame([$active, $deleted], $rows->pluck('id')->all());
        $this->assertNotContains($otherTenant, $rows->pluck('id')->all());
        $this->assertSame('ecollect', $rows[0]->type);
        $this->assertSame('2026-01-02 03:04:05', $rows[0]->created_at);
        $this->assertSame('abc', json_decode($rows[0]->settings, true)['sc_code']);
        $this->assertNull($rows[0]->deleted_at);
        $this->assertSame('2026-03-04 05:06:07', $rows[1]->deleted_at);
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->fillCentralTenant();
        $this->createCentralPayment();

        $this->migrate();
        $before = [EntitySetting::stored()->updated_at, DB::table('electronic_payment_settings')->get()->all()];

        $this->migrate();

        $this->assertEquals($before, [EntitySetting::stored()->updated_at, DB::table('electronic_payment_settings')->get()->all()]);
        $this->assertSame(1, EntitySetting::count());
        $this->assertSame(1, DB::table('electronic_payment_settings')->count());
    }

    public function test_it_never_overwrites_values_the_tenant_already_has(): void
    {
        $this->fillCentralTenant();
        $id = $this->createCentralPayment();
        (new EntitySetting(['bank_account' => 'local-account']))->saveQuietly();
        DB::table('electronic_payment_settings')->insert([
            'id' => $id, 'type' => 'wompi', 'is_active' => false, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migrate();

        $this->assertSame('local-account', EntitySetting::stored()->bank_account);
        $this->assertSame('Municipio de Prueba', EntitySetting::stored()->entity);
        $this->assertSame('wompi', DB::table('electronic_payment_settings')->where('id', $id)->value('type'));
    }

    public function test_blank_central_values_never_fill_or_clear_anything(): void
    {
        $this->fillCentralTenant(['slogan' => null, 'address' => '']);
        (new EntitySetting(['slogan' => 'Local']))->saveQuietly();

        $this->migrate();

        $this->assertSame('Local', EntitySetting::stored()->slogan);
        $this->assertNull(EntitySetting::stored()->address);
    }

    public function test_a_tenant_without_central_data_gets_no_rows(): void
    {
        $this->central()->table('tenants')->where('id', $this->tenant->id)->update(array_fill_keys(EntitySetting::COLUMNS, null));

        $this->migrate();

        $this->assertSame(0, EntitySetting::count());
        $this->assertSame(0, DB::table('electronic_payment_settings')->count());
    }

    public function test_it_does_nothing_without_an_initialized_tenant(): void
    {
        $this->fillCentralTenant();
        $this->createCentralPayment();

        tenancy()->end();
        $this->migrate();
        tenancy()->initialize($this->tenant);

        $this->assertSame(0, EntitySetting::count());
        $this->assertSame(0, DB::table('electronic_payment_settings')->count());
    }
}
