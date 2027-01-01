<?php

namespace Tests\Office\Feature\IcaTax;

use App\Console\Commands\MigrateDfuIcaTax;
use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Models\Parties\Party;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Models\Treasury\IcaTax\YearSetting;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

/**
 * Workflow G: `dfu:ica-tax` against a small Financiero in sqlite. One
 * registered company files 2023, corrects it and pays the first version at
 * the cash desk; its 2022 return was reversed (401); a person who never
 * registered filed 2023; an agent filed one ReteICA return.
 */
class MigrateDfuIcaTaxCommandTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures(TenantFeature::IcaTax, TenantFeature::Parties, TenantFeature::TreasuryLedger);
        Http::fake();

        config(['database.connections.dfu_source' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::connection('dfu_source')->getPdo();
        $this->createSource();
    }

    protected function tearDown(): void
    {
        DB::purge('dfu_source');
        parent::tearDown();
    }

    public function test_it_imports_the_registry_declarations_receipts_and_opens_the_ledger(): void
    {
        $this->artisan('dfu:ica-tax', $this->commandOptions())->assertExitCode(MigrateDfuIcaTax::EXIT_WARNINGS);

        $company = Taxpayer::query()->where('legacy_id', 'rl:1')->with('party')->firstOrFail();
        $this->assertSame('900111222', $company->party->identification_number);
        $this->assertSame(71, $company->party->financiero_id, 'the party is copied from terceros and linked');
        $this->assertSame('M-1', $company->registration_number);

        $first = Declaration::query()->where('legacy_id', '100')->firstOrFail();
        $correction = Declaration::query()->where('legacy_id', '101')->firstOrFail();
        $this->assertSame(DeclarationStatus::SUPERSEDED, $first->status);
        $this->assertNull($first->in_force_key);
        $this->assertSame(DeclarationStatus::FILED, $correction->status);
        $this->assertSame($first->id, $correction->replaces_id);
        $this->assertSame(2, $correction->version);
        $this->assertSame($correction->returnKey(), $correction->in_force_key);
        $this->assertSame(101, $correction->number);
        $this->assertSame(InterestMode::FROZEN, $correction->interest_mode);
        $this->assertSame('700000.00', MoneyFactory::toDecimalString($correction->lineAmount(FormLine::ICA_TAX)));
        $this->assertSame('714000.00', MoneyFactory::toDecimalString($correction->total_payable));

        $voided = Declaration::query()->where('legacy_id', '102')->firstOrFail();
        $this->assertSame(DeclarationStatus::VOIDED, $voided->status);
        $this->assertSame(['2023-03-01', '2023-03-01', '2024-04-01'], [LocalDate::of($voided->voided_at), LocalDate::of($voided->filed_at), LocalDate::of($correction->filed_at)], 'the day Financiero says');

        $unregistered = Declaration::query()->where('legacy_id', '103')->with('taxpayer.party')->firstOrFail();
        $this->assertSame('1020', $unregistered->taxpayer->party->identification_number);
        $this->assertSame('ter:1020', $unregistered->taxpayer->legacy_id);

        $receipt = PaymentSlip::query()->where('legacy_receipt_id', 5000)->firstOrFail();
        $this->assertNull($receipt->number);
        $this->assertSame(PaymentSlipStatus::PAID, $receipt->status);
        $this->assertSame($first->id, $receipt->declaration_id);

        $withholding = Declaration::query()->where('legacy_id', 'ret:7')->with('withholdingDetails')->firstOrFail();
        $this->assertSame(FormType::WITHHOLDING, $withholding->form_type);
        $this->assertSame(1, $withholding->period);
        $this->assertSame(DeclarationStatus::FILED, $withholding->status);
        $this->assertCount(1, $withholding->withholdingDetails);
        $this->assertSame('P11', $withholding->posting_components[0]['financiero_code']);
        $this->assertTrue(Taxpayer::query()->where('legacy_id', 'rl:2')->value('is_withholding_agent'));

        $slips = app(PaymentSlipService::class);
        $this->assertSame('36000.00', MoneyFactory::toDecimalString(ImputationAllocator::total($slips->outstanding($correction))), 'the correction less the receipt on the first version');
        $this->assertSame('500000.00', MoneyFactory::toDecimalString(ImputationAllocator::total($slips->outstanding($unregistered))));
        $this->assertSame('0.00', MoneyFactory::toDecimalString(ImputationAllocator::total($slips->outstanding($withholding))));

        $this->assertTrue(YearSetting::query()->where('fiscal_year', 2023)->where('interest_mode', InterestMode::FROZEN)->exists());
        $this->assertTrue(DB::table('dfu_migration_log')->where('section', 'like', 'ica_tax.%')->where('status', 'warning')->whereNotNull('run_id')->exists());
        Http::assertNothingSent();
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->artisan('dfu:ica-tax', $this->commandOptions())->assertExitCode(MigrateDfuIcaTax::EXIT_WARNINGS);
        $counts = [Party::query()->count(), Taxpayer::query()->count(), Declaration::query()->count(), PaymentSlip::query()->count(), Transaction::query()->count()];
        $lines = Declaration::query()->where('legacy_id', '101')->firstOrFail()->lines()->count();

        $this->artisan('dfu:ica-tax', $this->commandOptions())->assertExitCode(MigrateDfuIcaTax::EXIT_WARNINGS);

        $this->assertSame($counts, [Party::query()->count(), Taxpayer::query()->count(), Declaration::query()->count(), PaymentSlip::query()->count(), Transaction::query()->count()]);
        $this->assertSame($lines, Declaration::query()->where('legacy_id', '101')->firstOrFail()->lines()->count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $this->artisan('dfu:ica-tax', $this->commandOptions(['--dry-run' => true]))->assertExitCode(MigrateDfuIcaTax::EXIT_WARNINGS);

        $this->assertSame(0, Taxpayer::query()->count());
        $this->assertSame(0, Declaration::query()->count());
        $this->assertSame(0, Transaction::query()->count());
        $this->assertSame(0, DB::table('dfu_migration_log')->count());
    }

    public function test_verify_matches_after_an_import_and_fails_on_a_difference(): void
    {
        $this->artisan('dfu:ica-tax', $this->commandOptions(['--verify' => true]))->assertExitCode(MigrateDfuIcaTax::EXIT_WARNINGS);

        $this->src()->table('tesoreciboscaja')->insert(['id_recibos' => 5001, 'id_recaudo' => 101, 'fecha' => '2024-05-01', 'vigencia' => '2024', 'tipo' => '2', 'estado' => 'S', 'valor' => 36000]);

        $this->artisan('dfu:ica-tax', $this->commandOptions(['--verify' => true, '--only' => ['preflight']]))->assertExitCode(1);
        $this->assertTrue(DB::table('dfu_migration_log')->where('section', 'ica_tax.verify')->where('entity', 'receipts')->exists());
    }

    public function test_only_runs_the_named_sections(): void
    {
        $this->artisan('dfu:ica-tax', $this->commandOptions(['--only' => ['catalogs', 'registry']]))->assertExitCode(MigrateDfuIcaTax::SUCCESS);

        $this->assertSame(2, Taxpayer::query()->count());
        $this->assertSame(0, Declaration::query()->count());

        $this->artisan('dfu:ica-tax', $this->commandOptions(['--only' => ['nonsense']]))->assertExitCode(1);
    }

    public function test_it_refuses_without_the_parties_and_ledger_flags(): void
    {
        TenantFeature::Parties->deactivate($this->tenant);

        $this->artisan('dfu:ica-tax', $this->commandOptions())->assertExitCode(1);
        $this->assertSame(0, Taxpayer::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function commandOptions(array $overrides = []): array
    {
        return ['--source-db' => ':memory:', '--source-driver' => 'sqlite', ...$overrides];
    }

    private function src(): Connection
    {
        return DB::connection('dfu_source');
    }

    private function createSource(): void
    {
        $schema = $this->src()->getSchemaBuilder();

        $schema->create('terceros', function (Blueprint $table) {
            $table->integer('id_tercero');
            foreach (['nombre1', 'nombre2', 'apellido1', 'apellido2', 'razonsocial', 'direccion', 'telefono', 'celular', 'email', 'web', 'cedulanit', 'codver', 'depto', 'mnpio', 'contribuyente', 'estado'] as $column) {
                $table->string($column)->nullable();
            }
            $table->integer('tipodoc')->nullable();
            $table->integer('persona')->nullable();
            $table->integer('regimen')->nullable();
        });
        $schema->create('tesoparametros', function (Blueprint $table) {
            $table->string('estado');
            $table->decimal('tmindustria', 15, 2);
            foreach (['desindustria', 'desavisos', 'desbomberil', 'intindustria', 'intavisos', 'intbomberil', 'actreondeoica'] as $column) {
                $table->string($column);
            }
        });
        $schema->create('codigosciiu', function (Blueprint $table) {
            $table->integer('id');
            foreach (['codigo', 'nombre', 'division', 'grupo', 'version', 'seccion'] as $column) {
                $table->string($column)->nullable();
            }
            $table->decimal('porcentaje', 8, 3);
        });
        $schema->create('tesoingresos_ica_det', function (Blueprint $table) {
            $table->integer('id_det');
            foreach (['codigo', 'concepto', 'modulo', 'tipoconce', 'cuentapres', 'cuenta_clasificadora', 'estado', 'vigencia', 'fuente'] as $column) {
                $table->string($column)->nullable();
            }
            $table->decimal('porcentaje', 8, 3)->nullable();
        });
        $schema->create('tesorepresentantelegal', function (Blueprint $table) {
            $table->integer('id');
            foreach (['cedulanit', 'fecha', 'estado', 'nom_comercial', 'matricula', 'fecha_matricula', 'fecha_inicio', 'fecha_novedad', 'tipo_matricula', 'estado_temporal', 'estado_retenedor', 'estado_autoretenedor', 'estado_gran', 'estado_alumbrado'] as $column) {
                $table->string($column)->nullable();
            }
        });
        $schema->create('tesoindustria', function (Blueprint $table) {
            $table->integer('id_industria');
            foreach (['fecha', 'vigencia', 'ageliquidado', 'tipo', 'tercero', 'estado', 'numcorreccion', 'consorciounion', 'actividadespat', 'tipo_mov', 'tipcalculo', 'tipoingreso', 'fecha_reversion', 'concepto_reversion'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['valortotal', 'ncuotas', 'pagos', 'nestablecimientos'] as $column) {
                $table->decimal($column, 15, 2)->nullable();
            }
        });
        $schema->create('tesoindustria_det', function (Blueprint $table) {
            $table->integer('id_industria');
            $table->string('estado');
            foreach (['industria', 'avisos', 'bomberil', 'retenciones', 'sanciones', 'intereses', 'valortotal', 'totalpagar', 'antivigant', 'antivigact', 'saldofavor', 'vadescuento', 'valordescuento'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            foreach (['22', '24', '25', '26', '28', '32', '36', '36a', '36b', '36c', '37', '37a', '37b', '37c', '37p', '38', '39'] as $line) {
                $table->decimal('formulario_id'.$line, 15, 2)->default(0);
            }
        });
        $schema->create('tesoreciboscaja', function (Blueprint $table) {
            $table->integer('id_recibos');
            $table->integer('id_recaudo');
            foreach (['fecha', 'vigencia', 'tipo', 'estado'] as $column) {
                $table->string($column);
            }
            $table->decimal('valor', 15, 2);
        });
        $schema->create('tesoindustriaretenciones_cab', function (Blueprint $table) {
            $table->integer('id');
            foreach (['fecha', 'periodo', 'mes', 'tercero', 'banco', 'concepto', 'estado', 'vigencia'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['valor', 'sanciones', 'intereses'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
        });
        $schema->create('tesoindustriaretenciones_det', function (Blueprint $table) {
            $table->integer('id_cab');
            $table->string('tercero');
            $table->decimal('valor', 15, 2);
            $table->string('estado');
        });

        // Row by row: the columns of a company and of a person differ.
        foreach ([
            ['id_tercero' => 71, 'cedulanit' => '900111222', 'tipodoc' => 31, 'persona' => 1, 'razonsocial' => 'COMERCIAL SAS', 'estado' => 'S', 'contribuyente' => '1'],
            ['id_tercero' => 72, 'cedulanit' => '800555666', 'tipodoc' => 31, 'persona' => 1, 'razonsocial' => 'AGENTE SA', 'estado' => 'S', 'contribuyente' => '1'],
            ['id_tercero' => 73, 'cedulanit' => '1020', 'tipodoc' => 13, 'persona' => 2, 'nombre1' => 'ANA', 'apellido1' => 'PEREZ', 'estado' => 'S', 'contribuyente' => '1'],
        ] as $tercero) {
            $this->src()->table('terceros')->insert($tercero);
        }
        $this->src()->table('tesoparametros')->insert(['estado' => 'S', 'tmindustria' => 500000, 'desindustria' => 'N', 'desavisos' => 'N', 'desbomberil' => 'N', 'intindustria' => 'S', 'intavisos' => 'N', 'intbomberil' => 'N', 'actreondeoica' => 'N']);
        $this->src()->table('codigosciiu')->insert(['id' => 1, 'codigo' => '4711', 'nombre' => 'COMERCIO AL POR MENOR', 'porcentaje' => 7, 'seccion' => 'G', 'version' => '4']);
        $this->src()->table('tesorepresentantelegal')->insert([
            ['id' => 1, 'cedulanit' => '900111222', 'fecha' => '2020-01-10', 'estado' => 'S', 'nom_comercial' => 'TIENDA', 'matricula' => 'M-1', 'fecha_inicio' => '2020-01-10', 'tipo_matricula' => '1', 'estado_retenedor' => 'N'],
            ['id' => 2, 'cedulanit' => '800555666', 'fecha' => '2019-05-01', 'estado' => 'S', 'nom_comercial' => 'AGENTE', 'matricula' => 'M-2', 'fecha_inicio' => '2019-05-01', 'tipo_matricula' => '1', 'estado_retenedor' => 'S'],
        ]);

        $declaration = fn (int $id, string $year, string $taxpayer, string $date, string $state, string $movement = '201', string $corrects = '') => [
            'id_industria' => $id, 'vigencia' => $year, 'tercero' => $taxpayer, 'fecha' => $date, 'estado' => $state, 'tipo_mov' => $movement,
            'numcorreccion' => $corrects, 'ncuotas' => 1, 'tipcalculo' => '1', 'tipoingreso' => '01', 'nestablecimientos' => 1,
        ];
        $this->src()->table('tesoindustria')->insert([
            $declaration(100, '2023', '900111222', '2024-03-01', 'P'),
            $declaration(101, '2023', '900111222', '2024-04-01', 'S', corrects: '100'),
            $declaration(102, '2022', '900111222', '2023-03-01', 'S'),
            $declaration(102, '2022', '900111222', '2023-03-15', 'S', '401'),
            $declaration(103, '2023', '1020', '2024-03-10', 'S'),
        ]);

        $detail = fn (int $id, int $tax, int $fire) => [
            'id_industria' => $id, 'estado' => 'S', 'industria' => $tax, 'bomberil' => $fire, 'valortotal' => $tax + $fire,
            'totalpagar' => $tax + $fire, 'formulario_id25' => $tax + $fire, 'formulario_id38' => $tax + $fire,
        ];
        $this->src()->table('tesoindustria_det')->insert([$detail(100, 665000, 13000), $detail(101, 700000, 14000), $detail(102, 500000, 0), $detail(103, 500000, 0)]);
        $this->src()->table('tesoreciboscaja')->insert(['id_recibos' => 5000, 'id_recaudo' => 100, 'fecha' => '2024-03-05', 'vigencia' => '2024', 'tipo' => '2', 'estado' => 'S', 'valor' => 678000]);

        $this->src()->table('tesoindustriaretenciones_cab')->insert(['id' => 7, 'fecha' => '2023-02-10', 'periodo' => '1', 'mes' => '01', 'tercero' => '800555666', 'estado' => 'S', 'vigencia' => '2023', 'valor' => 30000]);
        $this->src()->table('tesoindustriaretenciones_det')->insert(['id_cab' => 7, 'tercero' => '1020', 'valor' => 30000, 'estado' => 'S']);
    }
}
