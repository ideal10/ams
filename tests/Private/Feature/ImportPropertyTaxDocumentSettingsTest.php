<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use Database\Factories\Private\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * The one-time import of the property tax document settings from the tenant's
 * Financiero database, a SQLite file standing in for it.
 */
class ImportPropertyTaxDocumentSettingsTest extends TenantTestCase
{
    private string $legacyDatabasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->legacyDatabasePath = tempnam(sys_get_temp_dir(), 'legacy').'.sqlite';
        touch($this->legacyDatabasePath);
        config(['database.connections.financiero' => ['driver' => 'sqlite', 'database' => $this->legacyDatabasePath]]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('tenant'.$this->tenant->id.'legacy');
        @unlink($this->legacyDatabasePath);

        parent::tearDown();
    }

    public function test_it_imports_every_setting_from_financiero(): void
    {
        $this->seedFinanciero();

        $this->artisan('treasury:import-document-settings', ['--tenant' => [$this->tenant->id]])->assertExitCode(0);
        tenancy()->initialize($this->tenant);

        $this->assertSame([
            'treasurer_name' => 'MURILLO HERNANDEZ LUZ OMAIRA',
            'clearance_signer_name' => 'PEDRO PEREZ',
            'clearance_signer_title' => 'SECRETARIO DE HACIENDA',
            'legal_basis_text' => 'Acuerdo 015 de 2016',
            'appeal_text' => 'los artículos 720 y 722 y siguientes del Acuerdo 015 de 2016',
            'barcode_prefix' => '415',
            'barcode_code' => '7709998001234',
        ], DocumentSetting::current()->only([
            'treasurer_name', 'clearance_signer_name', 'clearance_signer_title',
            'legal_basis_text', 'appeal_text', 'barcode_prefix', 'barcode_code',
        ]));
    }

    public function test_values_already_set_in_ams_are_kept_unless_forced(): void
    {
        $this->seedFinanciero();
        DocumentSettingFactory::new()->create(['treasurer_name' => 'Set in AMS', 'barcode_prefix' => null, 'barcode_code' => null]);

        $this->artisan('treasury:import-document-settings', ['--tenant' => [$this->tenant->id]])->assertExitCode(0);
        tenancy()->initialize($this->tenant);

        $this->assertSame('Set in AMS', DocumentSetting::current()->treasurer_name);
        $this->assertSame('415', DocumentSetting::current()->barcode_prefix);
        $this->assertSame(1, DocumentSetting::count());

        $this->artisan('treasury:import-document-settings', ['--tenant' => [$this->tenant->id], '--force' => true])->assertExitCode(0);
        tenancy()->initialize($this->tenant);

        $this->assertSame('MURILLO HERNANDEZ LUZ OMAIRA', DocumentSetting::current()->treasurer_name);
    }

    public function test_tables_financiero_lacks_leave_their_settings_empty(): void
    {
        $this->legacy()->getSchemaBuilder()->create('tesoparametros', function ($table) {
            $table->string('nombreteso');
            $table->string('estado');
        });
        $this->legacy()->table('tesoparametros')->insert(['nombreteso' => 'TESORERO', 'estado' => 'S']);

        $this->artisan('treasury:import-document-settings', ['--tenant' => [$this->tenant->id]])->assertExitCode(0);
        tenancy()->initialize($this->tenant);

        $this->assertSame('TESORERO', DocumentSetting::current()->treasurer_name);
        $this->assertNull(DocumentSetting::current()->barcode_prefix);
    }

    public function test_an_unreachable_financiero_database_fails_the_tenant(): void
    {
        config(['database.connections.financiero' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/legacy.sqlite']]);

        $this->artisan('treasury:import-document-settings', ['--tenant' => [$this->tenant->id]])->assertExitCode(1);
        tenancy()->initialize($this->tenant);

        $this->assertFalse(DocumentSetting::query()->exists());
    }

    private function legacy(): Connection
    {
        return DB::connectUsing('tenant'.$this->tenant->id.'legacy', ['driver' => 'sqlite', 'database' => $this->legacyDatabasePath], true);
    }

    /**
     * Financiero's tables with the active rows the import reads, plus
     * inactive rows it must skip.
     */
    private function seedFinanciero(): void
    {
        $schema = $this->legacy()->getSchemaBuilder();

        $schema->create('tesoparametros', function ($table) {
            $table->string('nombreteso');
            $table->string('estado');
        });
        $schema->create('configbasica', function ($table) {
            $table->string('art_predial');
            $table->string('art_notificacion');
            $table->string('estado');
        });
        $schema->create('firmaspdf_det', function ($table) {
            $table->integer('idfirmas');
            $table->integer('orden');
            $table->string('funcionario');
            $table->string('titulo');
            $table->string('estado');
        });
        $schema->create('codigosbarras', function ($table) {
            $table->string('codini');
            $table->string('codigo');
            $table->string('tipo');
            $table->string('estado');
        });

        $this->legacy()->table('tesoparametros')->insert(['nombreteso' => 'MURILLO HERNANDEZ LUZ OMAIRA', 'estado' => 'S']);
        $this->legacy()->table('configbasica')->insert(['art_predial' => 'Acuerdo 015 de 2016', 'art_notificacion' => 'artículos 720 y 722', 'estado' => 'S']);
        $this->legacy()->table('firmaspdf_det')->insert([
            ['idfirmas' => 8, 'orden' => 2, 'funcionario' => 'OTRA PERSONA', 'titulo' => 'OTRO', 'estado' => 'S'],
            ['idfirmas' => 8, 'orden' => 1, 'funcionario' => 'PEDRO PEREZ', 'titulo' => 'SECRETARIO DE HACIENDA', 'estado' => 'S'],
            ['idfirmas' => 3, 'orden' => 0, 'funcionario' => 'NO ES PAZ Y SALVO', 'titulo' => 'X', 'estado' => 'S'],
        ]);
        $this->legacy()->table('codigosbarras')->insert([
            ['codini' => '999', 'codigo' => '1', 'tipo' => '02', 'estado' => 'S'],
            ['codini' => '415', 'codigo' => '7709998001234', 'tipo' => '01', 'estado' => 'S'],
        ]);
    }
}
