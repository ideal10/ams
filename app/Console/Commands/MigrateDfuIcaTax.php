<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Models\Tenant;
use App\Office\Services\Treasury\IcaTax\Import\IcaImportReport;
use App\Office\Services\Treasury\IcaTax\Import\LegacyIcaImporter;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Part of the `dfu:` namespace: moves Financiero's ICA (registry,
 * declarations, ReteICA returns, cash receipts) into AMS's ICA tables and
 * opens the ledger for it (docs/plans/ica-tax.md, section 5).
 *
 * It only reads Financiero and can run again: every write is keyed by the
 * legacy id. `--dry-run` runs the whole import inside a transaction it rolls
 * back. `--verify` compares Financiero and AMS by year and state and fails
 * on any difference. Findings for staff go to `dfu_migration_log` under one
 * run id and, with `--report`, to a JSON file.
 *
 * Exit codes: 0 clean, 2 finished with findings to review, 1 failed or
 * verification differences.
 *
 * USAGE:
 *   php artisan dfu:ica-tax --tenant=<id> --source-db=<financiero db> [--dry-run] [--only=registry]
 *   php artisan dfu:ica-tax --all --source-db-prefix=financiero_ --verify
 */
class MigrateDfuIcaTax extends Command
{
    public const int EXIT_WARNINGS = 2;

    protected $signature = 'dfu:ica-tax
        {--tenant=* : Tenant ids; the current tenant when none is given}
        {--all : Every tenant with the ica-tax flag on}
        {--only=* : Sections to run (preflight, catalogs, registry, declarations, withholdings, payments, ledger)}
        {--dry-run : Run everything and roll it back}
        {--verify : Compare Financiero and AMS after the run}
        {--report= : Write the report as JSON to this path}
        {--source-db= : Source Financiero database}
        {--source-db-prefix= : With several tenants, the source database is this prefix plus the tenant id}
        {--source-host=127.0.0.1 : Source database host}
        {--source-port=3306 : Source database port}
        {--source-user= : Source database user}
        {--source-password= : Source database password}
        {--source-driver=mysql : Source database driver (mysql|sqlite)}';

    protected $description = 'Import Financiero ICA (registry, declarations, withholdings, receipts) into AMS';

    private const string SOURCE = 'dfu_source';

    public function handle(LegacyIcaImporter $importer): int
    {
        $sections = $this->option('only') === [] ? LegacyIcaImporter::SECTIONS : array_values(array_intersect(LegacyIcaImporter::SECTIONS, $this->option('only')));
        $unknown = array_diff($this->option('only'), LegacyIcaImporter::SECTIONS);

        if ($unknown !== []) {
            $this->error('Unknown sections: '.implode(', ', $unknown));

            return self::FAILURE;
        }

        $tenants = $this->tenants();

        if ($tenants === null) {
            return self::FAILURE;
        }

        $lock = Cache::lock('dfu-ica-tax', 6 * 3600);

        if (! $lock->get()) {
            $this->error('Another dfu:ica-tax run is in progress; wait for it to finish.');

            return self::FAILURE;
        }

        try {
            $exit = self::SUCCESS;
            $reports = [];

            foreach ($tenants as $tenant) {
                [$code, $report] = $this->importTenant($importer, $tenant, $sections, count($tenants) > 1);
                if ($code === self::FAILURE) {
                    $exit = self::FAILURE;
                } elseif ($code === self::EXIT_WARNINGS && $exit === self::SUCCESS) {
                    $exit = self::EXIT_WARNINGS;
                }

                $reports[$tenant?->getTenantKey() ?? 'current'] = $report;
            }

            if ($this->option('report')) {
                file_put_contents($this->option('report'), json_encode($reports, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                $this->info("Report written to {$this->option('report')}.");
            }

            return $exit;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<string>  $sections
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function importTenant(LegacyIcaImporter $importer, ?Tenant $tenant, array $sections, bool $several): array
    {
        if ($tenant !== null) {
            tenancy()->initialize($tenant);
        }

        $label = tenant()?->getTenantKey() ?? 'current';
        $this->info("=== dfu:ica-tax — {$label} ===");

        if (! TenantFeature::Parties->active() || ! TenantFeature::TreasuryLedger->active()) {
            $this->error('The parties and treasury-ledger flags must be on: taxpayers are parties, and imported debt opens the ledger.');

            return [self::FAILURE, ['error' => 'flags off']];
        }

        $database = $this->option('source-db') ?: ($this->option('source-db-prefix') ? $this->option('source-db-prefix').$label : null);

        if ($database === null || ($several && ! $this->option('source-db-prefix'))) {
            $this->error('Give --source-db for one tenant, or --source-db-prefix for several.');

            return [self::FAILURE, ['error' => 'no source database']];
        }

        if (! $this->connectSource($database)) {
            return [self::FAILURE, ['error' => 'cannot connect to the source database']];
        }

        $this->ensureMigrationLogTable();
        $report = new IcaImportReport;
        $runId = (string) Str::ulid();
        $dryRun = (bool) $this->option('dry-run');

        try {
            DB::beginTransaction();
            $importer->run(DB::connection(self::SOURCE), $sections, $report);

            if ($this->option('verify')) {
                $importer->verify(DB::connection(self::SOURCE), $report);
            }

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            $this->error("Import failed and was rolled back: {$exception->getMessage()}");
            $this->log($runId, $dryRun, 'run', 'exception', null, $exception->getMessage(), 'failed');

            return [self::FAILURE, ['error' => $exception->getMessage(), ...$report->toArray()]];
        }

        foreach ($report->warnings as $warning) {
            $this->log($runId, $dryRun, $warning['section'], $warning['entity'], $warning['legacy_id'], $warning['message'], 'warning');
        }

        foreach ($report->differences as $difference) {
            $this->log($runId, $dryRun, 'verify', $difference['check'], $difference['key'], "Financiero {$difference['financiero']}, AMS {$difference['ams']}", 'failed');
        }

        $this->summary($report, $runId, $dryRun);

        if ($report->hasDifferences()) {
            return [self::FAILURE, [...$report->toArray(), 'run_id' => $runId]];
        }

        return [$report->warnings === [] ? self::SUCCESS : self::EXIT_WARNINGS, [...$report->toArray(), 'run_id' => $runId]];
    }

    /**
     * @return list<Tenant|null>|null null when the tenants cannot be resolved
     */
    private function tenants(): ?array
    {
        if ($this->option('all')) {
            return Tenant::query()->get()->filter(fn (Tenant $tenant) => TenantFeature::IcaTax->active($tenant))->values()->all();
        }

        if ($this->option('tenant') === []) {
            if (tenant() === null) {
                $this->error('Give --tenant or --all.');

                return null;
            }

            return [null];
        }

        $tenants = [];

        foreach ($this->option('tenant') as $id) {
            $tenant = Tenant::query()->find($id);

            if ($tenant === null) {
                $this->error("Tenant '{$id}' not found.");

                return null;
            }

            $tenants[] = $tenant;
        }

        return $tenants;
    }

    private function connectSource(string $database): bool
    {
        $driver = $this->option('source-driver') ?: 'mysql';
        config(['database.connections.'.self::SOURCE => $driver === 'sqlite'
            ? ['driver' => 'sqlite', 'database' => $database, 'prefix' => '']
            : [
                'driver' => $driver,
                'host' => $this->option('source-host'),
                'port' => (int) $this->option('source-port'),
                'database' => $database,
                'username' => $this->option('source-user'),
                'password' => $this->option('source-password') ?? '',
                'charset' => 'utf8',
                'prefix' => '',
            ]]);

        // A sqlite :memory: source (the tests) must keep its open connection.
        if ($database !== ':memory:') {
            DB::purge(self::SOURCE);
        }

        try {
            DB::connection(self::SOURCE)->getPdo();
        } catch (Throwable $exception) {
            $this->error("Cannot connect to the source database: {$exception->getMessage()}");

            return false;
        }

        return true;
    }

    private function ensureMigrationLogTable(): void
    {
        if (Schema::hasTable('dfu_migration_log')) {
            if (! Schema::hasColumn('dfu_migration_log', 'run_id')) {
                Schema::table('dfu_migration_log', fn (Blueprint $table) => $table->string('run_id', 26)->nullable());
            }

            return;
        }

        Schema::create('dfu_migration_log', function (Blueprint $table) {
            $table->id();
            $table->string('section');
            $table->string('entity');
            $table->string('v0_1_id')->nullable();
            $table->string('v0_2_id')->nullable();
            $table->string('status')->default('ok');
            $table->text('message')->nullable();
            $table->string('run_id', 26)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('section');
            $table->index('entity');
            $table->index('status');
        });
    }

    private function log(string $runId, bool $dryRun, string $section, string $entity, ?string $legacyId, string $message, string $status): void
    {
        if ($dryRun) {
            return;
        }

        DB::table('dfu_migration_log')->insert([
            'section' => 'ica_tax.'.$section,
            'entity' => $entity,
            'v0_1_id' => $legacyId,
            'v0_2_id' => null,
            'status' => $status,
            'message' => $message,
            'run_id' => $runId,
            'created_at' => now(),
        ]);
    }

    private function summary(IcaImportReport $report, string $runId, bool $dryRun): void
    {
        foreach ($report->counts as $section => $counts) {
            $this->line(sprintf('  %-13s %s', $section, collect($counts)->map(fn (int $count, string $key) => "{$key}: {$count}")->implode(', ')));
        }

        if ($report->warnings !== []) {
            $this->warn(count($report->warnings).' findings to review'.($dryRun ? ' (dry run: not logged).' : ": SELECT section, entity, v0_1_id, message FROM dfu_migration_log WHERE run_id = '{$runId}';"));
        }

        if ($report->verified !== []) {
            $report->hasDifferences()
                ? $this->error(count($report->differences).' of '.count($report->verified).' verification checks differ.')
                : $this->info('All '.count($report->verified).' verification checks match.');
        }

        if ($dryRun) {
            $this->warn('[DRY RUN] Everything was rolled back.');
        }
    }
}
