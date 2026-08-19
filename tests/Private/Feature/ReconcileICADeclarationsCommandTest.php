<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\ICATax\Declaration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

/**
 * Integration test for the treasury:reconcile-ica-declarations Artisan
 * command — a read-only report, so these assertions focus on exit code
 * (match vs. mismatch) rather than table output formatting.
 */
class ReconcileICADeclarationsCommandTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.ica_reconcile' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::connection('ica_reconcile')->getPdo();

        Schema::connection('ica_reconcile')->create('tesoindustria', function (Blueprint $table) {
            $table->id('id_industria');
            $table->integer('ageliquidado');
            $table->decimal('valortotal', 20, 2)->default(0);
            $table->string('estado')->default('S');
        });
    }

    protected function tearDown(): void
    {
        DB::purge('ica_reconcile');
        parent::tearDown();
    }

    private function commandOptions(array $overrides = []): array
    {
        return array_merge([
            '--source-db' => ':memory:',
            '--source-user' => 'ignored-for-sqlite',
        ], $overrides);
    }

    public function test_it_matches_when_counts_and_sums_agree(): void
    {
        DB::connection('ica_reconcile')->table('tesoindustria')->insert([
            'ageliquidado' => 2025,
            'valortotal' => 12000,
            'estado' => 'S',
        ]);

        Declaration::create([
            'fiscal_year' => 2025,
            'taxpayer_identification_number' => '900123456',
            'calculation_mode' => 'manual',
            'total' => 12000,
        ]);

        $this->artisan('treasury:reconcile-ica-declarations', $this->commandOptions(['--from-year' => 2025, '--to-year' => 2025]))
            ->assertExitCode(0);
    }

    public function test_it_reports_a_mismatch_when_ams_is_missing_a_declaration(): void
    {
        DB::connection('ica_reconcile')->table('tesoindustria')->insert([
            'ageliquidado' => 2025,
            'valortotal' => 12000,
            'estado' => 'S',
        ]);

        $this->artisan('treasury:reconcile-ica-declarations', $this->commandOptions(['--from-year' => 2025, '--to-year' => 2025]))
            ->assertExitCode(1);
    }

    public function test_voided_legacy_declarations_are_excluded(): void
    {
        DB::connection('ica_reconcile')->table('tesoindustria')->insert([
            ['ageliquidado' => 2025, 'valortotal' => 12000, 'estado' => 'S'],
            ['ageliquidado' => 2025, 'valortotal' => 99999, 'estado' => 'N'],
        ]);

        Declaration::create([
            'fiscal_year' => 2025,
            'taxpayer_identification_number' => '900123456',
            'calculation_mode' => 'manual',
            'total' => 12000,
        ]);

        $this->artisan('treasury:reconcile-ica-declarations', $this->commandOptions(['--from-year' => 2025, '--to-year' => 2025]))
            ->assertExitCode(0);
    }

    public function test_it_fails_without_a_source_db(): void
    {
        $this->artisan('treasury:reconcile-ica-declarations', ['--source-user' => 'x'])
            ->assertExitCode(1);
    }
}
