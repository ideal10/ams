<?php

namespace Tests\Office\Feature;

use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

/**
 * Integration test for the dfu:property-tax-agreements Artisan command.
 *
 * Source DB: SQLite in-memory under the 'dfu_source' connection key, following the
 * same pre-caching approach as MigrateDFUCommandTest.
 * Target DB: real tenant database initialised by TenantTestCase.
 */
class MigrateDfuPropertyTaxAgreementsCommandTest extends TenantTestCase
{
    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.dfu_source' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::connection('dfu_source')->getPdo();

        $this->createSourceSchema();

        $this->property = PropertyFactory::new()->create(['cadastral_code' => '01-02-03']);
    }

    protected function tearDown(): void
    {
        DB::purge('dfu_source');
        parent::tearDown();
    }

    private function src(): Connection
    {
        return DB::connection('dfu_source');
    }

    private function commandOptions(array $overrides = []): array
    {
        return array_merge([
            '--source-db' => ':memory:',
            '--source-driver' => 'sqlite',
        ], $overrides);
    }

    private function createSourceSchema(): void
    {
        $this->src()->getSchemaBuilder()->create('tesoacuerdopredial', function ($table) {
            $table->increments('idacuerdo');
            $table->string('codcatastral');
            $table->string('vigencia');
            $table->string('tipinteres')->nullable();
            $table->integer('cuotas')->nullable();
            $table->date('fecha_acuerdo');
            $table->decimal('valor_pago', 15, 2);
            $table->string('estado');
            $table->string('tercero')->nullable();
            $table->string('recibo')->nullable();
            $table->string('usuario')->nullable();
        });

        $this->src()->getSchemaBuilder()->create('tesoacuerdopredial_det', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('idacuerdo');
            $table->decimal('predial', 15, 2)->nullable();
            $table->decimal('intpredial', 15, 2)->nullable();
            $table->decimal('descuenint', 15, 2)->nullable();
            $table->decimal('bomberil', 15, 2)->nullable();
            $table->decimal('intbomberil', 15, 2)->nullable();
            $table->decimal('ambiente', 15, 2)->nullable();
            $table->decimal('intambiente', 15, 2)->nullable();
            $table->decimal('descuento', 15, 2)->nullable();
            $table->decimal('valtotal', 15, 2)->nullable();
            $table->decimal('tasa', 15, 4)->nullable();
            $table->string('vigencia');
            $table->string('estado')->nullable();
            $table->integer('diasmora')->nullable();
            $table->decimal('alumbrado', 15, 2)->nullable();
        });

        $this->src()->getSchemaBuilder()->create('tesoacuerdopredial_pagos', function ($table) {
            $table->increments('id');
            $table->integer('cuota');
            $table->unsignedInteger('idacuerdo');
            $table->date('fecha_pago');
            $table->decimal('valor_pago', 15, 2);
            $table->integer('porcentaje_valor')->nullable();
            $table->string('estado')->nullable();
        });

        $this->src()->getSchemaBuilder()->create('tesoautorizapredial', function ($table) {
            $table->increments('id_auto');
            $table->string('codcatastral');
            $table->date('fecha_auto');
            $table->date('fecha_pago');
            $table->decimal('valor_pago', 15, 2);
            $table->string('detalle_pago')->nullable();
            $table->string('autoriza')->nullable();
            $table->integer('liquidacion')->nullable();
            $table->integer('recibocaja')->nullable();
            $table->string('elabora')->nullable();
            $table->string('estado')->nullable();
        });

        $this->src()->getSchemaBuilder()->create('tesoabono', function ($table) {
            $table->increments('id_abono');
            $table->unsignedInteger('idacuerdo');
            $table->date('fecha');
            $table->string('tercero')->nullable();
            $table->decimal('valortotal', 15, 2);
            $table->string('concepto')->nullable();
            $table->string('estado');
            $table->string('tipomovimiento');
        });

        $this->src()->getSchemaBuilder()->create('tesoabono_det', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('id_abono');
            $table->string('vigencia');
            $table->string('codcatastral')->nullable();
            $table->decimal('valor', 15, 2);
            $table->string('estado')->nullable();
            $table->string('tipomovimiento')->nullable();
        });
    }

    private function seedAgreementWithInstallments(): void
    {
        $this->src()->table('tesoacuerdopredial')->insert([
            'idacuerdo' => 1,
            'codcatastral' => '01-02-03',
            'vigencia' => '2024',
            'fecha_acuerdo' => '2024-01-15',
            'valor_pago' => 1000,
            'estado' => 'S',
            'tercero' => '900123456',
            'usuario' => '1234567',
        ]);

        $this->src()->table('tesoacuerdopredial_det')->insert([
            'idacuerdo' => 1,
            'valtotal' => 1000,
            'vigencia' => '2024',
            'estado' => 'S',
        ]);

        $this->src()->table('tesoacuerdopredial_pagos')->insert([
            ['cuota' => 1, 'idacuerdo' => 1, 'fecha_pago' => '2024-02-15', 'valor_pago' => 500, 'estado' => 'S'],
            ['cuota' => 2, 'idacuerdo' => 1, 'fecha_pago' => '2024-03-15', 'valor_pago' => 500, 'estado' => 'S'],
        ]);
    }

    // ── Agreements ───────────────────────────────────────────────────────────

    public function test_migrates_agreement_with_installments(): void
    {
        $this->seedAgreementWithInstallments();

        $this->artisan('dfu:property-tax-agreements', $this->commandOptions())->assertExitCode(0);

        $agreement = Agreement::firstOrFail();
        $this->assertSame($this->property->id, $agreement->property_id);
        $this->assertSame(1, $agreement->consecutive);
        $this->assertEquals([2024], $agreement->years);
        $this->assertNull($agreement->account_statement_id);
        $this->assertNull($agreement->annulled_at);
        $this->assertSame('2024-01-15', LocalDate::of($agreement->agreed_at));

        $installments = AgreementInstallment::orderBy('number')->get();
        $this->assertCount(2, $installments);
        $this->assertSame(1, $installments[0]->number);
        $this->assertSame('500.00', MoneyFactory::toDecimalString($installments[0]->amount));
    }

    public function test_marks_agreement_annulled_when_source_estado_is_n(): void
    {
        $this->seedAgreementWithInstallments();
        $this->src()->table('tesoacuerdopredial')->where('idacuerdo', 1)->update(['estado' => 'N']);

        $this->artisan('dfu:property-tax-agreements', $this->commandOptions())->assertExitCode(0);

        $this->assertNotNull(Agreement::firstOrFail()->annulled_at);
    }

    public function test_agreement_migration_is_idempotent(): void
    {
        $this->seedAgreementWithInstallments();

        $this->artisan('dfu:property-tax-agreements', $this->commandOptions())->assertExitCode(0);
        $this->artisan('dfu:property-tax-agreements', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(1, Agreement::count());
        $this->assertSame(2, AgreementInstallment::count());
    }

    public function test_dry_run_makes_no_writes(): void
    {
        $this->seedAgreementWithInstallments();

        $this->artisan('dfu:property-tax-agreements', $this->commandOptions(['--dry-run' => true]))
            ->assertExitCode(0);

        $this->assertSame(0, Agreement::count());
    }

    public function test_skips_agreement_when_property_not_found(): void
    {
        $this->src()->table('tesoacuerdopredial')->insert([
            'idacuerdo' => 2,
            'codcatastral' => 'unknown-code',
            'vigencia' => '2024',
            'fecha_acuerdo' => '2024-01-15',
            'valor_pago' => 1000,
            'estado' => 'S',
        ]);

        $this->artisan('dfu:property-tax-agreements', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(0, Agreement::count());
    }

    // ── Authorized invoices ──────────────────────────────────────────────────

    public function test_migrates_authorized_invoice(): void
    {
        $this->src()->table('tesoautorizapredial')->insert([
            'id_auto' => 1,
            'codcatastral' => '01-02-03',
            'fecha_auto' => '2024-04-01',
            'fecha_pago' => '2024-05-01',
            'valor_pago' => 750,
            'elabora' => '1234567',
            'estado' => 'S',
        ]);

        $this->artisan('dfu:property-tax-agreements', $this->commandOptions())->assertExitCode(0);

        $invoice = AuthorizedInvoice::firstOrFail();
        $this->assertSame($this->property->id, $invoice->property_id);
        $this->assertSame(1, $invoice->consecutive);
        $this->assertNull($invoice->account_statement_id);
        // Payable through its whole due day in Bogotá, as the invoices made here are.
        $this->assertTrue($invoice->due_date->equalTo('2024-05-02 04:59:59'));
    }

    // ── Agreement payments (abonos) ──────────────────────────────────────────

    public function test_migrates_agreement_payment_and_marks_installment_paid(): void
    {
        $this->seedAgreementWithInstallments();

        $this->src()->table('tesoabono')->insert([
            'id_abono' => 1,
            'idacuerdo' => 1,
            'fecha' => '2024-02-10',
            'valortotal' => 500,
            'estado' => 'S',
            'tipomovimiento' => '201',
        ]);

        $this->artisan('dfu:property-tax-agreements', $this->commandOptions())->assertExitCode(0);

        $payment = AgreementPayment::firstOrFail();
        $agreement = Agreement::firstOrFail();
        $this->assertSame($agreement->id, $payment->agreement_id);
        $this->assertSame(1, $payment->consecutive);

        $paidInstallment = AgreementInstallment::where('number', 1)->firstOrFail();
        $this->assertNotNull($paidInstallment->paid_at);
        $unpaidInstallment = AgreementInstallment::where('number', 2)->firstOrFail();
        $this->assertNull($unpaidInstallment->paid_at);
    }

    public function test_ignores_abono_rows_with_other_tipomovimiento(): void
    {
        $this->seedAgreementWithInstallments();

        $this->src()->table('tesoabono')->insert([
            'id_abono' => 1,
            'idacuerdo' => 1,
            'fecha' => '2024-02-10',
            'valortotal' => 500,
            'estado' => 'S',
            'tipomovimiento' => '401',
        ]);

        $this->artisan('dfu:property-tax-agreements', $this->commandOptions())->assertExitCode(0);

        $this->assertSame(0, AgreementPayment::count());
    }
}
