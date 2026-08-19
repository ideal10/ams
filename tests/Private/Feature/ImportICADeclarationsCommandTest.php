<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\ICATax\Declaration;
use App\Private\Models\Treasury\ICATax\EconomicActivity;
use App\Private\Models\Treasury\ICATax\Sanction;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

/**
 * Integration test for the treasury:import-ica-declarations Artisan command.
 *
 * Source DB: SQLite in-memory, pre-cached under the 'ica_declaration_import'
 * connection key before the command runs (same technique as
 * ImportICACatalogsCommandTest / MigrateDFUCommandTest).
 *
 * Target DB: real tenant database initialised by TenantTestCase with the
 * ica_tax_* schema already migrated.
 */
class ImportICADeclarationsCommandTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.ica_declaration_import' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::connection('ica_declaration_import')->getPdo();

        $this->createSourceSchema();
    }

    protected function tearDown(): void
    {
        DB::purge('ica_declaration_import');
        parent::tearDown();
    }

    private function commandOptions(array $overrides = []): array
    {
        return array_merge([
            '--source-db' => ':memory:',
            '--source-user' => 'ignored-for-sqlite',
        ], $overrides);
    }

    public function test_it_imports_a_full_declaration(): void
    {
        $activity = EconomicActivity::create(['code' => '4711', 'name' => 'Comercio', 'rate' => 10, 'version' => 4]);
        $sanction = Sanction::create(['name' => 'Extemporaneidad', 'rate' => 5, 'legacy_sanction_id' => '1']);

        $this->seedDeclaration(1001, [
            'ageliquidado' => 2025,
            'tercero' => '900123456',
            'tipcalculo' => '1',
            'estado' => 'S',
        ]);

        $this->artisan('treasury:import-ica-declarations', $this->commandOptions())
            ->assertExitCode(0);

        $this->assertSame(1, Declaration::count());
        $declaration = Declaration::first();

        $this->assertSame(2025, (int) $declaration->fiscal_year);
        $this->assertSame('900123456', $declaration->taxpayer_identification_number);
        $this->assertSame('automatic', $declaration->calculation_mode->value);
        $this->assertSame('1001', $declaration->legacy_declaration_id);
        $this->assertSame('10000.00', MoneyFactory::toDecimalString($declaration->industria_tax_value));

        $this->assertNotNull($declaration->taxableBase);
        $this->assertSame('1000000.00', MoneyFactory::toDecimalString($declaration->taxableBase->gross_income));

        $this->assertSame(1, $declaration->activityDetails()->count());
        $detail = $declaration->activityDetails()->first();
        $this->assertSame($activity->id, $detail->economic_activity_id);

        $this->assertSame(1, $declaration->sanctions()->count());
        $line = $declaration->sanctions()->first();
        $this->assertSame($sanction->id, $line->sanction_id);

        $this->assertSame(1, DB::table('ica_declaration_import_log')->where('status', 'ok')->count());
    }

    public function test_voided_declarations_import_as_soft_deleted(): void
    {
        $this->seedDeclaration(2001, ['estado' => 'N']);

        $this->artisan('treasury:import-ica-declarations', $this->commandOptions())
            ->assertExitCode(0);

        $this->assertSame(0, Declaration::count());
        $this->assertSame(1, Declaration::withTrashed()->count());
        $this->assertNotNull(Declaration::withTrashed()->first()->deleted_at);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->seedDeclaration(3001);

        $this->artisan('treasury:import-ica-declarations', $this->commandOptions(['--dry-run' => true]))
            ->assertExitCode(0);

        $this->assertSame(0, Declaration::withTrashed()->count());
        $this->assertFalse(Schema::hasTable('ica_declaration_import_log'));
    }

    public function test_it_is_idempotent(): void
    {
        $this->seedDeclaration(4001);

        $this->artisan('treasury:import-ica-declarations', $this->commandOptions())->assertExitCode(0);
        $this->artisan('treasury:import-ica-declarations', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(1, Declaration::count());
    }

    public function test_it_filters_by_from_and_to_year(): void
    {
        $this->seedDeclaration(5001, ['ageliquidado' => 2024]);
        $this->seedDeclaration(5002, ['ageliquidado' => 2026]);

        $this->artisan('treasury:import-ica-declarations', $this->commandOptions(['--from-year' => 2026, '--to-year' => 2026]))
            ->assertExitCode(0);

        $this->assertSame(1, Declaration::count());
        $this->assertSame(2026, (int) Declaration::first()->fiscal_year);
    }

    public function test_favor_balance_sign_is_flipped_from_legacy_negative_to_ams_positive(): void
    {
        // Legacy stores saldofavor negative when there's a favor balance
        // (assigned straight from $sumtotal, which is <0 in that branch —
        // teso-industria.php:934-936), but AMS's DeclarationCalculator always
        // stores total_favor_balance as a positive magnitude.
        $this->seedDeclaration(6001, detOverrides: ['saldofavor' => -3500]);

        $this->artisan('treasury:import-ica-declarations', $this->commandOptions())
            ->assertExitCode(0);

        $declaration = Declaration::first();
        $this->assertSame('3500.00', MoneyFactory::toDecimalString($declaration->total_favor_balance));
    }

    public function test_it_fails_without_a_source_db(): void
    {
        $this->artisan('treasury:import-ica-declarations', ['--source-user' => 'x'])
            ->assertExitCode(1);
    }

    private function seedDeclaration(int $id, array $headerOverrides = [], array $detOverrides = []): void
    {
        $src = DB::connection('ica_declaration_import');

        $src->table('tesoindustria')->insert(array_merge([
            'id_industria' => $id,
            'fecha' => '2025-03-15',
            'vigencia' => 2025,
            'ageliquidado' => 2025,
            'tipo' => '1',
            'tercero' => '900123456',
            'valortotal' => 12000,
            'estado' => 'S',
            'ncuotas' => 1,
            'numcorreccion' => 0,
            'consorciounion' => 0,
            'actividadespat' => 0,
            'nestablecimientos' => 1,
            'tipo_mov' => '101',
            'tipcalculo' => '1',
            'tipoingreso' => '01',
        ], $headerOverrides));

        $src->table('tesoindustria_det')->insert(array_merge([
            'id_industria' => $id,
            'industria' => 10000,
            'avisos' => 1000,
            'formulario_id22' => 0,
            'bomberil' => 500,
            'formulario_id24' => 0,
            'formulario_id25' => 11500,
            'formulario_id26' => 0,
            'retenciones' => 0,
            'formulario_id28' => 0,
            'antivigant' => 0,
            'antivigact' => 0,
            'sanciones' => 500,
            'formulario_id32' => 0,
            'valortotal' => 12000,
            'saldofavor' => 0,
            'formulario_id36' => 0,
            'formulario_id36a' => 0,
            'formulario_id36b' => 0,
            'formulario_id36c' => 0,
            'vadescuento' => 0,
            'formulario_id37' => 0,
            'formulario_id37a' => 0,
            'formulario_id37b' => 0,
            'formulario_id37c' => 0,
            'formulario_id37p' => 0,
            'formulario_id38' => 12000,
            'formulario_id39' => 0,
            'totalpagar' => 12000,
        ], $detOverrides));

        $src->table('tesoindustria_gra')->insert([
            'idgravable' => $id,
            'id_industria' => $id,
            'formulario_id08' => 1000000,
            'formulario_id09' => 0,
            'formulario_id10' => 1000000,
            'formulario_id11' => 0,
            'formulario_id12' => 0,
            'formulario_id13' => 0,
            'formulario_id14' => 0,
            'formulario_id15' => 0,
            'formulario_id16' => 1000000,
            'formulario_id17' => 10000,
            'formulario_id18' => 0,
            'formulario_id19' => 0,
            'estado' => 'S',
        ]);

        $src->table('tesoindustria_ciiu')->insert([
            'id_industria' => $id,
            'codigociiu' => '4711',
            'tarifa' => 10,
            'ingreso' => 1000000,
            'valor' => 10000,
            'estado' => 'S',
            'vigencia' => 2025,
        ]);

        $src->table('tesoindustria_san')->insert([
            'idsanciones' => $id,
            'id_industria' => $id,
            'ddescuentos' => '1',
            'dndescuentos' => 'Extemporaneidad',
            'dporcentajes' => 5,
            'ddesvalores' => 500,
            'estado' => 'S',
        ]);
    }

    private function createSourceSchema(): void
    {
        $s = Schema::connection('ica_declaration_import');

        $s->create('tesoindustria', function (Blueprint $table) {
            $table->id('id_industria');
            $table->date('fecha');
            $table->integer('vigencia');
            $table->integer('ageliquidado');
            $table->string('tipo')->nullable();
            $table->string('tercero');
            $table->decimal('valortotal', 20, 2)->default(0);
            $table->string('estado')->default('S');
            $table->integer('ncuotas')->nullable();
            $table->integer('numcorreccion')->nullable();
            $table->boolean('consorciounion')->nullable();
            $table->boolean('actividadespat')->nullable();
            $table->integer('nestablecimientos')->nullable();
            $table->string('tipo_mov')->nullable();
            $table->string('tipcalculo')->nullable();
            $table->string('tipoingreso')->nullable();
        });

        $s->create('tesoindustria_det', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_industria');
            $table->decimal('industria', 20, 2)->default(0);
            $table->decimal('avisos', 20, 2)->default(0);
            $table->decimal('formulario_id22', 20, 2)->default(0);
            $table->decimal('bomberil', 20, 2)->default(0);
            $table->decimal('formulario_id24', 20, 2)->default(0);
            $table->decimal('formulario_id25', 20, 2)->default(0);
            $table->decimal('formulario_id26', 20, 2)->default(0);
            $table->decimal('retenciones', 20, 2)->default(0);
            $table->decimal('formulario_id28', 20, 2)->default(0);
            $table->decimal('antivigant', 20, 2)->default(0);
            $table->decimal('antivigact', 20, 2)->default(0);
            $table->decimal('sanciones', 20, 2)->default(0);
            $table->decimal('formulario_id32', 20, 2)->default(0);
            $table->decimal('valortotal', 20, 2)->default(0);
            $table->decimal('saldofavor', 20, 2)->default(0);
            $table->decimal('formulario_id36', 20, 2)->default(0);
            $table->decimal('formulario_id36a', 20, 2)->default(0);
            $table->decimal('formulario_id36b', 20, 2)->default(0);
            $table->decimal('formulario_id36c', 20, 2)->default(0);
            $table->decimal('vadescuento', 20, 2)->default(0);
            $table->decimal('formulario_id37', 20, 2)->default(0);
            $table->decimal('formulario_id37a', 20, 2)->default(0);
            $table->decimal('formulario_id37b', 20, 2)->default(0);
            $table->decimal('formulario_id37c', 20, 2)->default(0);
            $table->decimal('formulario_id37p', 20, 2)->default(0);
            $table->decimal('formulario_id38', 20, 2)->default(0);
            $table->decimal('formulario_id39', 20, 2)->default(0);
            $table->decimal('totalpagar', 20, 2)->default(0);
        });

        $s->create('tesoindustria_gra', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('idgravable');
            $table->unsignedBigInteger('id_industria');
            $table->decimal('formulario_id08', 20, 2)->default(0);
            $table->decimal('formulario_id09', 20, 2)->default(0);
            $table->decimal('formulario_id10', 20, 2)->default(0);
            $table->decimal('formulario_id11', 20, 2)->default(0);
            $table->decimal('formulario_id12', 20, 2)->default(0);
            $table->decimal('formulario_id13', 20, 2)->default(0);
            $table->decimal('formulario_id14', 20, 2)->default(0);
            $table->decimal('formulario_id15', 20, 2)->default(0);
            $table->decimal('formulario_id16', 20, 2)->default(0);
            $table->decimal('formulario_id17', 20, 2)->default(0);
            $table->decimal('formulario_id18', 20, 2)->default(0);
            $table->decimal('formulario_id19', 20, 2)->default(0);
            $table->string('estado')->default('S');
        });

        $s->create('tesoindustria_ciiu', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_industria');
            $table->string('codigociiu');
            $table->decimal('tarifa', 8, 3);
            $table->decimal('ingreso', 20, 2);
            $table->decimal('valor', 20, 2);
            $table->string('estado')->default('S');
            $table->integer('vigencia')->nullable();
        });

        $s->create('tesoindustria_san', function (Blueprint $table) {
            $table->id('idsanciones');
            $table->unsignedBigInteger('id_industria');
            $table->string('ddescuentos');
            $table->string('dndescuentos')->nullable();
            $table->decimal('dporcentajes', 8, 2)->nullable();
            $table->decimal('ddesvalores', 20, 2);
            $table->string('estado')->default('S');
        });
    }
}
