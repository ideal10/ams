<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\ICATax\EconomicActivity;
use App\Private\Models\Treasury\ICATax\RateSetting;
use App\Private\Models\Treasury\ICATax\Sanction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

/**
 * Integration test for the treasury:import-ica-catalogs Artisan command.
 *
 * Source DB: SQLite in-memory, pre-cached under the 'ica_catalog_import'
 * connection key before the command runs (same technique as
 * MigrateDFUCommandTest — Laravel's DatabaseManager reuses the cached
 * connection object rather than rebuilding it when the command's own
 * configureSourceConnection() calls config()).
 *
 * Target DB: real tenant database initialised by TenantTestCase with the
 * ica_tax_* schema already migrated.
 */
class ImportICACatalogsCommandTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.ica_catalog_import' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::connection('ica_catalog_import')->getPdo();

        $this->createSourceSchema();
    }

    protected function tearDown(): void
    {
        DB::purge('ica_catalog_import');
        parent::tearDown();
    }

    private function commandOptions(array $overrides = []): array
    {
        return array_merge([
            '--source-db' => ':memory:',
            '--source-user' => 'ignored-for-sqlite',
        ], $overrides);
    }

    public function test_it_imports_all_three_catalogs(): void
    {
        $this->seedSourceData();

        $this->artisan('treasury:import-ica-catalogs', $this->commandOptions())
            ->assertExitCode(0);

        $this->assertSame(1, EconomicActivity::count());
        $activity = EconomicActivity::first();
        $this->assertSame('4711', $activity->code);
        $this->assertSame('Comercio al por menor', $activity->name);
        $this->assertEquals(2.3, (float) $activity->rate);

        // Only codigo 01/02/03 land as rate settings — codigo 04 (GL-mapping
        // concepts) is out of scope for the catalog import.
        $this->assertSame(3, RateSetting::count());
        $commercial = RateSetting::where('type', 'commercial')->first();
        $this->assertEquals(9.66, (float) $commercial->value);
        $this->assertSame(2026, (int) $commercial->applies_from_year);

        $this->assertSame(1, Sanction::count());
        $sanction = Sanction::first();
        $this->assertSame('Extemporaneidad', $sanction->name);
        $this->assertSame('1', $sanction->legacy_sanction_id);
        $this->assertTrue((bool) $sanction->is_active);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->seedSourceData();

        $this->artisan('treasury:import-ica-catalogs', $this->commandOptions(['--dry-run' => true]))
            ->assertExitCode(0);

        $this->assertSame(0, EconomicActivity::count());
        $this->assertSame(0, RateSetting::count());
        $this->assertSame(0, Sanction::count());
    }

    public function test_it_is_idempotent(): void
    {
        $this->seedSourceData();

        $this->artisan('treasury:import-ica-catalogs', $this->commandOptions())->assertExitCode(0);
        $this->artisan('treasury:import-ica-catalogs', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(1, EconomicActivity::count());
        $this->assertSame(3, RateSetting::count());
        $this->assertSame(1, Sanction::count());
    }

    public function test_it_fails_without_a_source_db(): void
    {
        $this->artisan('treasury:import-ica-catalogs', ['--source-user' => 'x'])
            ->assertExitCode(1);
    }

    private function createSourceSchema(): void
    {
        $s = Schema::connection('ica_catalog_import');

        $s->create('codigosciiu', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->string('nombre');
            $table->decimal('porcentaje', 8, 3);
            $table->unsignedInteger('version');
        });

        $s->create('tesoingresos_ica', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->string('nombre');
            $table->string('tipo')->nullable();
            $table->string('estado')->default('S');
        });

        $s->create('tesoingresos_ica_det', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->string('concepto');
            $table->decimal('porcentaje', 8, 2);
            $table->integer('vigencia');
        });

        $s->create('tesosanciones', function (Blueprint $table) {
            $table->id();
            $table->string('id_sancion');
            $table->string('nombre');
            $table->decimal('porcentaje', 8, 2);
            $table->string('estado')->default('S');
        });
    }

    private function seedSourceData(): void
    {
        $src = DB::connection('ica_catalog_import');

        $src->table('codigosciiu')->insert([
            'codigo' => '4711',
            'nombre' => 'Comercio al por menor',
            'porcentaje' => 2.3,
            'version' => 4,
        ]);

        $src->table('tesoingresos_ica')->insert([
            ['codigo' => '01', 'nombre' => 'ACT COMERCIALES', 'tipo' => null, 'estado' => 'S'],
            ['codigo' => '02', 'nombre' => 'ACT INDUSTRIALES', 'tipo' => null, 'estado' => 'S'],
            ['codigo' => '03', 'nombre' => 'ACT DE SERVICIOS', 'tipo' => null, 'estado' => 'S'],
            ['codigo' => '04', 'nombre' => 'OTROS CONCEPTOS', 'tipo' => null, 'estado' => 'S'],
        ]);

        $src->table('tesoingresos_ica_det')->insert([
            ['codigo' => '01', 'concepto' => '01', 'porcentaje' => 9.66, 'vigencia' => 2026],
            ['codigo' => '02', 'concepto' => '02', 'porcentaje' => 6.9, 'vigencia' => 2026],
            ['codigo' => '03', 'concepto' => '03', 'porcentaje' => 9.66, 'vigencia' => 2026],
            // Not imported: codigo 04 is a GL-mapping concept, out of scope here.
            ['codigo' => '04', 'concepto' => 'P11', 'porcentaje' => 100, 'vigencia' => 2026],
        ]);

        $src->table('tesosanciones')->insert([
            'id_sancion' => '1',
            'nombre' => 'Extemporaneidad',
            'porcentaje' => 5,
            'estado' => 'S',
        ]);
    }
}
