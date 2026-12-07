<?php

/**
 * AMS Data Fixer Upper (DFU) - Laravel Migration
 *
 * RETIRED (2026-12-06): every v0.1 tenant has been migrated and no more need
 * migrating. The command is hidden from `artisan list` and kept only for
 * reference and emergency re-runs. New migration tooling belongs in the `dfu:`
 * namespace, which moves Financiero data into AMS (see
 * docs/data-tenancy-legacy.md, "The dfu: namespace").
 *
 * Migrates production tenant data from the v0.1 schema to the v0.2 schema.
 * See docs/data-tenancy-legacy.md ("Running migrate:dfu") for the operator guide.
 *
 * USAGE:
 *   php artisan migrate:dfu --central-db=<v0.1 central DB> --source-host --source-user --source-password
 *       migrates every v0.1 tenant (limit it with --only-v1-tenant=<uuid>)
 *   php artisan migrate:dfu --tenant=<v0.2 tenant id> --source-db=<v0.1 tenant DB> --source-user ...
 *       migrates one already-created tenant
 *   --remigrate (with --tenant) / --remigrate-all (with --central-db) drop and recreate the v0.2 tenant
 *       database(s) first; --force skips the confirmation. The source is validated before anything is dropped.
 *   --dry-run, --batch-size, --continue-on-error, --copy-legacy-credentials, --json=<path>
 *       see `php artisan migrate:dfu --help`
 *
 * REQUIREMENTS:
 *   - Laravel 13+, the v0.2 central schema applied (tenant databases are created per tenant)
 *   - Source DB(s) readable from the same host (use a read-only user, or a copy)
 *
 * SAFETY:
 *   - The source is only read; each section's writes run in one transaction on the tenant's database
 *   - Re-running is safe: rows are matched by natural key and keep their ids
 *   - Exit code 0 = clean, 2 = migrated with warnings, 1 = a section or tenant failed or was skipped
 *   - Warnings and failures are logged to the tenant's dfu_migration_log table
 */

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Office\Callables\Treasury\PropertyTax\ConceptCapCallables;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Models\EntitySetting;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\PropertyTaxDueDateResolver;
use App\Office\Support\Treasury\LegacyTimestamps;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class MigrateDFU extends Command
{
    protected $signature = 'migrate:dfu
        {--source-db= : Source v0.1 database name (single-tenant mode)}
        {--source-host=127.0.0.1 : Source database host}
        {--source-port=3306 : Source database port}
        {--source-user= : Source database username}
        {--source-password= : Source database password}
        {--source-driver=mysql : Source database driver (mysql|pgsql)}
        {--central-db= : v0.1 central database name — migrates all its tenants in one pass}
        {--source-db-prefix= : In central mode, prepend this to each v0.1 tenant UUID to resolve the local DB name, e.g. "tenant" gives tenant<uuid>}
        {--dry-run : Validate without writing}
        {--batch-size=500 : Records per batch}
        {--only-v1-tenant= : In central mode, migrate only the tenant with this v0.1 UUID}
        {--tenant= : Tenant ID — initializes tenancy before running so all writes go to that tenant\'s v0.2 database}
        {--remigrate : With --tenant, drop and recreate that tenant\'s v0.2 database before re-running the migration against --source-db. Leaves the central DB and other tenants untouched.}
        {--remigrate-all : With --central-db, apply --remigrate to every already-migrated tenant, resolving each one\'s v0.1 source DB automatically. Leaves the central DB and unmigrated tenants untouched.}
        {--json= : Write the per-tenant results of a central run to this file as JSON}
        {--force : Do not ask for confirmation before --remigrate/--remigrate-all drop databases}
        {--continue-on-error : Keep running the remaining sections after one fails (default: stop at the first failed section)}
        {--copy-legacy-credentials : Copy each v0.1 tenant\'s Financiero DB credentials onto the new tenant (default: do not)}
    ';

    protected $description = '[Retired] Migrate v0.1 tenant database to v0.2 schema (DFU)';

    /**
     * Retired: every v0.1 tenant has been migrated.
     *
     * @var bool
     */
    protected $hidden = true;

    /**
     * Caps run in ascending priority; Law 1995 builds on Law 44, which must therefore run first.
     *
     * @var array<string, int>
     */
    private const CAP_PRIORITIES = ['law44_of_1990' => 10, 'law1995_of_2019' => 20];

    /** @var string Source DB connection name */
    private string $src = 'dfu_source';

    private bool $dryRun = false;

    private bool $sectionFailed = false;

    /** @var array<int, array{v1: string, v2: ?string, name: ?string, status: string, warnings: int, seconds: float, detail: ?string}> One row per v0.1 tenant of the run. */
    private array $tenantResults = [];

    private float $tenantStartedAt = 0.0;

    /** @var array<string, int> How many records of each "property|fiscal year" this run has written so far (versions of a year can span chunks). */
    private array $recordOccurrences = [];

    /** Administrative charge found folded into the vigencias of the document being migrated. */
    private float $foldedAdministrativeCharge = 0.0;

    /** @var array<int, array<string, mixed>> Log rows waiting to be written once the section's transaction is over. */
    private array $logBuffer = [];

    private ?string $currentSection = null;

    private string $runId = '';

    /** @var array<string, int> Owner document types v0.1 wrote that v0.2 has no equivalent for, with how many owners carry each. */
    private array $unknownDocumentTypes = [];

    private int $batchSize = 500;

    /** @var array<string,string> v0.1 bigint predio_id → v0.2 ULID property_id */
    private array $predioIdMap = [];

    /** @var array<string,string> v0.1 bigint user_id → v0.2 ULID office_user_id */
    private array $userIdMap = [];

    /** Tenant's super_admin role id (false when missing), resolved lazily per tenant. */
    private int|false|null $superAdminRoleId = null;

    /** @var array Track migration stats */
    private array $stats = [];

    /** @var array Warnings/errors accumulated */
    private array $warnings = [];

    /** @var array<int, object|false> Cache: statuteByYearCache[$year] => statute row, or false if none */
    private array $statuteByYearCache = [];

    /** @var array<string, int|false> Cache: conceptRateIdCache["$type:$year"] => concept rate id, or false if none */
    private array $conceptRateIdCache = [];

    /** @var array<string, object|false> Cache: propertyRecordCache["$propertyUlid:$year"] => property_records row, or false if none */
    private array $propertyRecordCache = [];

    private CarbonInterface $migrationDate;

    private PropertyTaxDueDateResolver $dueDateResolver;

    private function ulid(): string
    {
        return strtolower((string) Str::ulid());
    }

    /**
     * The id a row already has in the target, or a fresh ULID when it is new, so
     * that re-running the import updates rows in place instead of re-keying them
     * (which would orphan everything that points at the old id).
     *
     * @param  array<string, mixed>  $key  Natural key identifying the row.
     */
    private function stableId(string $table, array $key): string
    {
        return DB::table($table)->where($key)->value('id') ?? $this->ulid();
    }

    public function handle(): int
    {
        $this->warn('migrate:dfu is retired: every v0.1 tenant has been migrated. Financiero data moves with the dfu: commands.');

        $this->runId = $this->ulid();
        $this->dryRun = (bool) $this->option('dry-run');
        $this->batchSize = (int) $this->option('batch-size');
        $this->migrationDate = Carbon::now();
        $this->dueDateResolver = app(PropertyTaxDueDateResolver::class);

        if ($message = $this->invalidOptionCombination()) {
            $this->error($message);

            return self::FAILURE;
        }

        $this->info('=== AMS Data Fixer Upper (DFU) — Laravel Migration ===');
        if ($this->dryRun) {
            $this->warn('[DRY RUN] No data will be written.');
        }

        // Two runs at once would race on natural keys, and a reset would drop a database mid-import.
        $lock = Cache::lock('migrate-dfu', 6 * 3600);
        if (! $lock->get()) {
            $this->error('Another migrate:dfu run is in progress; wait for it to finish.');

            return self::FAILURE;
        }

        try {
            return $this->migrate();
        } finally {
            $lock->release();
        }
    }

    private function migrate(): int
    {
        if ($this->option('remigrate-all')) {
            return $this->remigrateAll();
        }

        if ($this->option('central-db')) {
            return $this->migrateCentral();
        }

        if ($this->option('remigrate') && ! $this->option('tenant')) {
            $this->error('--remigrate requires --tenant.');

            return self::FAILURE;
        }

        // ── 0. Validate the source before anything destructive happens ───
        if (! $this->configureSourceConnection()) {
            return self::FAILURE;
        }

        // ── 1. Optional: initialize tenancy so writes go to tenant's v0.2 DB ─
        if ($tenantId = $this->option('tenant')) {
            $tenant = Tenant::query()->where('id', $tenantId)->first();
            if (! $tenant) {
                $this->error("✗ Tenant '{$tenantId}' not found.");

                return self::FAILURE;
            }

            if ($this->option('remigrate')) {
                if (! $this->confirmDestructiveReset([$tenant->tenancy_db_name])) {
                    return self::FAILURE;
                }

                $this->resetTenantDatabase($tenant);
            }

            tenancy()->initialize($tenant);
            $this->info("✓ Tenancy initialized for tenant: {$tenant->id} → DB: {$tenant->tenancy_db_name}");
        }

        // Every write below goes to the default connection: without tenancy that is the central
        // database, which must never receive tenant data.
        if (! tenancy()->initialized) {
            $this->error('Single-tenant mode needs --tenant=<v0.2 tenant id>; nothing was written. Use --central-db to migrate every v0.1 tenant.');

            return self::FAILURE;
        }

        // ── 2. Ensure migration log table exists (skipped in dry-run) ────────
        if (! $this->dryRun) {
            $this->ensureMigrationLogTable();
        }

        // ── 3. Detect source capabilities and run all sections ────────────
        $this->runAllSections();

        // ── 4. Summary ────────────────────────────────────────────────────
        $this->printSummary();

        return $this->exitCodeFor($this->currentTenantStatus());
    }

    /**
     * Options that contradict each other would otherwise be resolved silently
     * (one of them ignored), which is the wrong default for a destructive tool.
     */
    private function invalidOptionCombination(): ?string
    {
        if ($this->batchSize < 1) {
            return '--batch-size must be at least 1.';
        }

        if ($this->option('central-db') && $this->option('tenant')) {
            return '--central-db and --tenant cannot be combined; use --only-v1-tenant to limit central mode to one tenant.';
        }

        if ($this->option('central-db') && $this->option('remigrate') && ! $this->option('remigrate-all')) {
            return '--remigrate applies to a single --tenant; use --remigrate-all with --central-db.';
        }

        if ($this->option('only-v1-tenant') && ! $this->option('central-db')) {
            return '--only-v1-tenant requires --central-db.';
        }

        if ($this->option('central-db') && $this->option('source-db')) {
            return '--source-db names a single tenant database and cannot be combined with --central-db.';
        }

        if (! in_array($this->option('source-driver'), ['mysql', 'pgsql', 'sqlite'], true)) {
            return '--source-driver must be mysql, pgsql or sqlite.';
        }

        if ($this->option('source-driver') !== 'sqlite' && ($this->option('central-db') || $this->option('remigrate-all')) && ! $this->option('source-user')) {
            return '--source-user is required.';
        }

        return null;
    }

    // ═══════════════════════════════════════════════════════════════════════
    // RESULTS AND EXIT CODES
    // ═══════════════════════════════════════════════════════════════════════

    /** Everything migrated and no warning. */
    private const EXIT_CLEAN = 0;

    /** Something failed: a section, a whole tenant, or a tenant that had to be skipped. */
    private const EXIT_FAILED = 1;

    /** Everything migrated, but the run logged warnings worth reading (see dfu_migration_log). */
    private const EXIT_WARNINGS = 2;

    private function currentTenantStatus(): string
    {
        return match (true) {
            $this->sectionFailed => 'FAILED',
            count($this->warnings) > 0 => 'WARN',
            default => 'OK',
        };
    }

    private function exitCodeFor(string $status): int
    {
        return match ($status) {
            'FAILED', 'SKIPPED' => self::EXIT_FAILED,
            'WARN' => self::EXIT_WARNINGS,
            default => self::EXIT_CLEAN,
        };
    }

    private function recordTenantResult(string $status, string $v1Id, ?string $v2Id, ?string $name, ?string $detail = null): void
    {
        $this->tenantResults[] = [
            'v1' => $v1Id,
            'v2' => $v2Id,
            'name' => $name,
            'status' => $status,
            'warnings' => in_array($status, ['OK', 'WARN', 'FAILED'], true) ? count($this->warnings) : 0,
            'seconds' => round(microtime(true) - $this->tenantStartedAt, 1),
            'detail' => $detail ?? ($status === 'FAILED' && $this->sectionFailed ? 'a section failed' : null),
        ];
    }

    /**
     * Print one line per v0.1 tenant, optionally write the same data as JSON, and turn the worst
     * outcome into the command's exit code (0 clean, 2 warnings only, 1 failed or skipped).
     */
    private function finishRun(string $title): int
    {
        $this->info('');
        $this->info('═══════════════════════════════════════════════════════');
        $this->info($title.' — '.count($this->tenantResults).' tenant(s)');
        $this->info('═══════════════════════════════════════════════════════');

        $this->table(
            ['v0.1 tenant', 'v0.2 tenant', 'Name', 'Result', 'Warnings', 'Seconds', 'Detail'],
            array_map(fn (array $result) => [$result['v1'], $result['v2'] ?? '-', $result['name'] ?? '-', $result['status'], $result['warnings'], $result['seconds'], $result['detail'] ?? ''], $this->tenantResults),
        );

        if ($path = $this->option('json')) {
            // The run is already over: an unwritable path must be reported, not turn it into a crash.
            $written = @file_put_contents($path, json_encode([
                'run_id' => $this->runId,
                'dry_run' => $this->dryRun,
                'started_at' => $this->migrationDate->toIso8601String(),
                'finished_at' => now()->toIso8601String(),
                'tenants' => $this->tenantResults,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $written === false ? $this->error("Could not write the results to {$path}") : $this->info("Results written to {$path}");
        }

        $statuses = array_column($this->tenantResults, 'status');

        return match (true) {
            in_array('FAILED', $statuses, true), in_array('SKIPPED', $statuses, true) => self::EXIT_FAILED,
            in_array('WARN', $statuses, true) => self::EXIT_WARNINGS,
            default => self::EXIT_CLEAN,
        };
    }

    /**
     * Run every migration section into one v0.2 tenant (its database already exists and its v0.1 source
     * connection is wired) and record the outcome. Shared by central mode and --remigrate-all.
     */
    private function migrateIntoTenant(Tenant $v2Tenant, string $v1Id, ?string $name): void
    {
        tenancy()->initialize($v2Tenant);
        $this->info("  ✓ Tenancy initialized → DB: {$v2Tenant->tenancy_db_name}");

        $this->predioIdMap = [];
        $this->userIdMap = [];
        $this->superAdminRoleId = null;
        $this->stats = [];
        $this->warnings = [];
        $this->statuteByYearCache = [];
        $this->conceptRateIdCache = [];
        $this->propertyRecordCache = [];

        if (! $this->dryRun) {
            $this->ensureMigrationLogTable();
        }

        $this->runAllSections();
        $this->printSummary();

        $this->recordTenantResult($this->currentTenantStatus(), $v1Id, $v2Tenant->id, $name);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // CENTRAL MODE — migrate all v0.1 tenants in one pass
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateCentral(): int
    {
        $centralDb = $this->option('central-db');
        $prefix = $this->option('source-db-prefix');

        // Connect to the v0.1 central database using --source-* credentials
        $this->info("Connecting to v0.1 central DB: {$centralDb}");
        $centralConnection = 'dfu_central';
        config(['database.connections.'.$centralConnection => $this->sourceConnectionConfig($centralDb)]);

        try {
            DB::connection($centralConnection)->getPdo();
            $this->info("✓ Connected to central DB: {$centralDb}");
        } catch (Throwable $e) {
            $this->error("✗ Cannot connect to central DB: {$e->getMessage()}");

            return self::FAILURE;
        }

        $v1Tenants = DB::connection($centralConnection)->table('tenants')
            ->when($this->option('only-v1-tenant'), fn ($query, $v1Id) => $query->where('id', $v1Id))
            ->get();
        if ($this->option('only-v1-tenant') && $v1Tenants->isEmpty()) {
            $this->error("✗ No v0.1 tenant '{$this->option('only-v1-tenant')}' in the central database.");

            return self::FAILURE;
        }

        $domains = DB::connection($centralConnection)->table('domains')->get()->groupBy('tenant_id');

        // ── Detect whether this source install has 'firma'/'imagen' as real
        // columns on `tenants`, or only ever stores them inside the `data`
        // JSON column. This varies across legacy installs.
        $imageColumns = [
            'firma' => Schema::connection($centralConnection)->hasColumn('tenants', 'firma'),
            'imagen' => Schema::connection($centralConnection)->hasColumn('tenants', 'imagen'),
        ];

        $this->info("Found {$v1Tenants->count()} tenants in central DB.");

        $this->tenantResults = [];

        foreach ($v1Tenants as $v1Tenant) {
            $this->tenantStartedAt = microtime(true);
            $tenantName = json_decode($v1Tenant->data ?? '{}', true)['nombre'] ?? null;
            $this->info('');
            $this->info('══════════════════════════════════════════════════════');
            $this->info("TENANT: {$v1Tenant->id}");

            try {
                $data = json_decode($v1Tenant->data ?? '{}', true) ?? [];

                // ── Resolve source DB for this tenant ────────────────────────
                $sourceDb = $data['tenancy_db_name'] ?? null;
                if (! $sourceDb && $prefix !== null) {
                    $sourceDb = $prefix.$v1Tenant->id;
                } elseif (! $sourceDb) {
                    $this->error("  ✗ No tenancy_db_name for tenant {$v1Tenant->id}; skipping.");
                    $this->recordTenantResult('SKIPPED', $v1Tenant->id, null, $tenantName, 'no tenancy_db_name');

                    continue;
                }

                // ── Wire v0.2 source connection ───────────────────────────────
                config(['database.connections.'.$this->src => $this->sourceConnectionConfig($sourceDb)]);
                DB::purge($this->src);

                try {
                    DB::connection($this->src)->getPdo();
                    $this->info("  ✓ Connected to source DB: {$sourceDb}");
                } catch (Throwable $e) {
                    $this->error("  ✗ Cannot connect to source DB {$sourceDb}: {$e->getMessage()}; skipping.");
                    $this->recordTenantResult('SKIPPED', $v1Tenant->id, null, $tenantName, 'cannot connect to the source database');

                    continue;
                }

                // ── Create or find the v0.2 Tenant ───────────────────────────
                tenancy()->end();

                $v2Tenant = $this->findOrCreateV2Tenant($v1Tenant->id, $data, $v1Tenant->created_at);

                if (! $v2Tenant) {
                    $this->recordTenantResult($this->dryRun ? 'DRY RUN' : 'FAILED', $v1Tenant->id, null, $tenantName, $this->dryRun ? 'would create the tenant' : 'could not create the v0.2 tenant');

                    continue;
                }

                $this->migrateTenantImages($v2Tenant, $v1Tenant, $data, $imageColumns);

                // ── Create domains ────────────────────────────────────────────
                if (! $this->dryRun) {
                    foreach ($domains[$v1Tenant->id] ?? [] as $domain) {
                        $v2Tenant->domains()->firstOrCreate(['domain' => $domain->domain]);
                    }

                    $v2Tenant->provisionEntity();
                }

                $this->migrateIntoTenant($v2Tenant, $v1Tenant->id, $tenantName);
            } catch (Throwable $e) {
                $this->error("  ✗ Tenant aborted: {$e->getMessage()}");
                Log::error('DFU tenant run failed', ['exception' => $e]);
                $this->recordTenantResult('FAILED', $v1Tenant->id, null, $tenantName, $e->getMessage());
            } finally {
                tenancy()->end();
            }
        }

        return $this->finishRun('CENTRAL MIGRATION COMPLETE');
    }

    // ═══════════════════════════════════════════════════════════════════════
    // RE-MIGRATE — drop + recreate an already-migrated tenant's v0.2 DB, then
    // re-run the migration against its still-known v0.1 source DB.
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * --remigrate and --remigrate-all drop and recreate tenant databases, so
     * name them and require an explicit yes (or --force) before touching anything.
     *
     * @param  array<int, string|null>  $databaseNames
     */
    private function confirmDestructiveReset(array $databaseNames): bool
    {
        if ($this->dryRun || $this->option('force')) {
            return true;
        }

        $this->warn('This will DROP and recreate these v0.2 tenant databases:');

        foreach ($databaseNames as $name) {
            $this->line("  - {$name}");
        }

        if (! $this->confirm('Continue?', false)) {
            $this->error('Aborted: nothing was dropped. Pass --force to run without confirmation.');

            return false;
        }

        return true;
    }

    /**
     * Drop and recreate a single tenant's physical v0.2 database, then run
     * its tenant migrations to restore a clean v0.2 schema. Only this
     * tenant's database is touched — the central DB and every other tenant
     * are left untouched.
     */
    private function resetTenantDatabase(Tenant $tenant): void
    {
        if ($this->dryRun) {
            $this->warn("  [DRY RUN] Would drop and recreate database for tenant {$tenant->id} ({$tenant->tenancy_db_name}).");

            return;
        }

        $this->warn("  ⚠ Dropping and recreating v0.2 database for tenant {$tenant->id} ({$tenant->tenancy_db_name})...");

        // Release any open connection this process holds to the tenant's database
        // first — most drivers (e.g. PostgreSQL) refuse to drop a database that
        // still has active connections, including our own.
        tenancy()->end();

        $manager = $tenant->database()->manager();

        if ($manager->databaseExists($tenant->database()->getName())) {
            $manager->deleteDatabase($tenant);
        }

        $manager->createDatabase($tenant);

        if (Artisan::call('tenants:migrate', ['--tenants' => [$tenant->id]]) !== 0) {
            throw new \RuntimeException("Tenant migrations failed for {$tenant->id}: ".trim(Artisan::output()));
        }

        $this->info("  ✓ Recreated v0.2 database and ran tenant migrations for {$tenant->id}");
    }

    /**
     * Apply {@see resetTenantDatabase()} + a full DFU re-run to every tenant
     * that was already migrated (identified by a stored v0.1 UUID), resolving
     * each one's v0.1 source DB from the v0.1 central DB, exactly like
     * central mode does when first migrating it. The v0.1 central DB is only
     * read from, and tenants with no stored v0.1 UUID are left untouched.
     */
    private function remigrateAll(): int
    {
        $centralDb = $this->option('central-db');
        $prefix = $this->option('source-db-prefix');

        if (! $centralDb) {
            $this->error('--remigrate-all requires --central-db.');

            return self::FAILURE;
        }

        $this->info("Connecting to v0.1 central DB: {$centralDb}");
        $centralConnection = 'dfu_central';
        config(['database.connections.'.$centralConnection => $this->sourceConnectionConfig($centralDb)]);

        try {
            DB::connection($centralConnection)->getPdo();
            $this->info("✓ Connected to central DB: {$centralDb}");
        } catch (Throwable $e) {
            $this->error("✗ Cannot connect to central DB: {$e->getMessage()}");

            return self::FAILURE;
        }

        $v1Tenants = DB::connection($centralConnection)->table('tenants')->get()->keyBy('id');

        tenancy()->end();

        $v2Tenants = Tenant::query()->whereNotNull('data->v0_1_id')
            ->when($this->option('only-v1-tenant'), fn ($query, $v1Id) => $query->where('data->v0_1_id', $v1Id))
            ->get();
        if ($this->option('only-v1-tenant') && $v2Tenants->isEmpty()) {
            $this->error("✗ No already-migrated v0.2 tenant for the v0.1 tenant '{$this->option('only-v1-tenant')}'.");

            return self::FAILURE;
        }

        $this->info("Found {$v2Tenants->count()} already-migrated v0.2 tenant(s).");

        if (! $this->confirmDestructiveReset($v2Tenants->map(fn (Tenant $tenant) => $tenant->tenancy_db_name)->all())) {
            return self::FAILURE;
        }

        $this->tenantResults = [];

        foreach ($v2Tenants as $v2Tenant) {
            $this->tenantStartedAt = microtime(true);
            $v1Id = $v2Tenant->v0_1_id;
            $v1Tenant = $v1Tenants->get($v1Id);

            $this->info('');
            $this->info('══════════════════════════════════════════════════════');
            $this->info("TENANT: {$v2Tenant->id} (v0.1 id: {$v1Id})");

            try {
                if (! $v1Tenant) {
                    $this->error("  ✗ No v0.1 tenant {$v1Id} found in central DB; skipping.");
                    $this->recordTenantResult('SKIPPED', $v1Id, $v2Tenant->id, $v2Tenant->name, 'v0.1 tenant not found in the central database');

                    continue;
                }

                $data = json_decode($v1Tenant->data ?? '{}', true) ?? [];

                $sourceDb = $data['tenancy_db_name'] ?? null;
                if (! $sourceDb && $prefix !== null) {
                    $sourceDb = $prefix.$v1Id;
                } elseif (! $sourceDb) {
                    $this->error("  ✗ No tenancy_db_name for v0.1 tenant {$v1Id}; skipping.");
                    $this->recordTenantResult('SKIPPED', $v1Id, $v2Tenant->id, $v2Tenant->name, 'no tenancy_db_name');

                    continue;
                }

                config(['database.connections.'.$this->src => $this->sourceConnectionConfig($sourceDb)]);
                DB::purge($this->src);

                try {
                    DB::connection($this->src)->getPdo();
                    $this->info("  ✓ Connected to source DB: {$sourceDb}");
                } catch (Throwable $e) {
                    $this->error("  ✗ Cannot connect to source DB {$sourceDb}: {$e->getMessage()}; skipping.");
                    $this->recordTenantResult('SKIPPED', $v1Id, $v2Tenant->id, $v2Tenant->name, 'cannot connect to the source database');

                    continue;
                }

                $this->resetTenantDatabase($v2Tenant);

                $this->migrateIntoTenant($v2Tenant, $v1Id, $v2Tenant->name);

                tenancy()->end();
            } catch (Throwable $e) {
                $this->error("  ✗ Tenant aborted: {$e->getMessage()}");
                Log::error('DFU tenant run failed', ['exception' => $e]);
                $this->recordTenantResult('FAILED', $v1Id, $v2Tenant->id, $v2Tenant->name, $e->getMessage());
            } finally {
                tenancy()->end();
            }
        }

        return $this->finishRun('RE-MIGRATION COMPLETE');
    }

    /**
     * Create a v0.2 Tenant from v0.1 central JSON data, or return an existing one
     * if the v0.1 UUID was already migrated (idempotent by v0.1 UUID in legacy_database_credentials).
     */
    private function findOrCreateV2Tenant(string $v1Id, array $data, ?string $createdAt): ?Tenant
    {
        // Check if already migrated by v0.1 UUID stored in legacy_database_credentials
        $existing = Tenant::query()->where('data->v0_1_id', $v1Id)->first();
        if ($existing) {
            $this->info("  ✓ Tenant already migrated → v0.2 id: {$existing->id}");

            return $existing;
        }

        $attrs = ['name' => $data['nombre'] ?? 'Sin nombre'];

        // The entity's own data lives in its tenant database (`entity_settings`).
        $settings = [
            'department' => $data['departamento'] ?? 'Sin departamento',
            'entity' => $data['entidad'] ?? null,
            'identification_number' => $data['nit'] ?? null,
            'identification_type' => 'nit',
            'slogan' => $data['lema'] ?? null,
            'address' => $data['direccion'] ?? null,
            'email' => $data['correo'] ?? null,
            'website' => $data['pagina'] ?? null,
            'phone_number' => $data['telefono'] ?? null,
            'bank_account' => $data['cuentaBanco'] ?? null,
        ];

        // Only copied on request: the v0.1 credentials point at the production Financiero
        // database, and a non-production import must not inherit them.
        $legacyCreds = $this->option('copy-legacy-credentials') ? ($data['financiero_db'] ?? []) : [];

        if ($this->dryRun) {
            $name = $attrs['name'];
            $this->info("  [DRY RUN] Would create tenant: {$name} (v0.1 id: {$v1Id})");

            return null;
        }

        try {
            $tenant = Tenant::create(array_merge($attrs, [
                'v0_1_id' => $v1Id,
                'legacy_database_credentials' => $legacyCreds,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]));
            $tenant->run(fn () => EntitySetting::current()->fill($settings)->save());
            $this->info("  ✓ Created v0.2 tenant: {$tenant->id} ({$tenant->name})");

            return $tenant;
        } catch (Throwable $e) {
            $this->error("  ✗ Failed to create v0.2 tenant: {$e->getMessage()}");

            return null;
        }
    }

    /**
     * Migrate the v0.1 tenant's 'firma' (signature) and 'imagen' (logo) images
     * onto the v0.2 tenant's public disk.
     *
     * Each field may live as a real column on `tenants` or as a key inside the
     * `data` JSON column (varies per legacy install), and its value may be raw
     * base64, a `data:image/...;base64,` URI, or a storage-relative path from
     * the v0.1 app's own filesystem. Only DB credentials are available here, so
     * storage-path values can't be fetched — they're recorded as a warning for
     * manual follow-up instead.
     *
     * @param  array<string,mixed>  $data
     * @param  array<string,bool>  $imageColumns  Whether each v0.1 field is a real column
     */
    private function migrateTenantImages(Tenant $v2Tenant, object $v1Tenant, array $data, array $imageColumns): void
    {
        foreach (['imagen' => 'logo', 'firma' => 'signature'] as $v1Key => $v2Key) {
            $raw = $imageColumns[$v1Key] ? ($v1Tenant->{$v1Key} ?? null) : ($data[$v1Key] ?? null);

            if (! $raw || ! is_string($raw)) {
                continue;
            }

            $this->migrateTenantImage($v2Tenant, $v2Key, $raw);
        }
    }

    private function migrateTenantImage(Tenant $v2Tenant, string $key, string $raw): void
    {
        if ($this->dryRun) {
            $this->info("  [DRY RUN] Would migrate tenant {$key} image.");

            return;
        }

        $binary = $this->decodeTenantImageBinary($raw);

        if ($binary === null) {
            $tenantData = $v2Tenant->data ?? [];
            $tenantData[$key.'_legacy_path'] = $raw;
            $v2Tenant->data = $tenantData;
            $v2Tenant->save();

            $this->warnings[] = "Tenant {$v2Tenant->id}: {$key} looks like a v0.1 storage path ({$raw}); "
                .'DFU has no filesystem access to the source app, so it must be copied manually.';

            return;
        }

        $extension = $this->detectImageExtension($binary) ?? 'bin';
        $path = "tenants/{$v2Tenant->id}/{$key}.{$extension}";
        Storage::disk('public')->put($path, $binary);

        $tenantData = $v2Tenant->data ?? [];
        $tenantData[$key.'_path'] = $path;
        $v2Tenant->data = $tenantData;
        $v2Tenant->save();

        $this->info("  ✓ Migrated tenant {$key} image → {$path}");
    }

    /**
     * Decode a v0.1 'firma'/'imagen' value into raw image bytes, or null if it
     * isn't image data (most likely a storage path instead).
     */
    private function decodeTenantImageBinary(string $raw): ?string
    {
        if (preg_match('/^data:image\/[a-zA-Z]+;base64,(.+)$/', $raw, $matches)) {
            $raw = $matches[1];
        }

        // A storage path (e.g. "tenants/abc123.png") contains a separator and
        // isn't valid base64 — treat it as a path rather than attempt to decode it.
        if (str_contains($raw, '/') && ! preg_match('/^[A-Za-z0-9+\/]+={0,2}$/', $raw)) {
            return null;
        }

        $binary = base64_decode($raw, true);

        if (! $binary) {
            return null;
        }

        return $this->detectImageExtension($binary) !== null ? $binary : null;
    }

    private function detectImageExtension(string $binary): ?string
    {
        return match (true) {
            str_starts_with($binary, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($binary, "\x89PNG\r\n\x1a\n") => 'png',
            str_starts_with($binary, 'GIF87a'), str_starts_with($binary, 'GIF89a') => 'gif',
            str_starts_with($binary, 'BM') => 'bmp',
            str_starts_with($binary, 'RIFF') && str_contains(substr($binary, 8, 4), 'WEBP') => 'webp',
            default => null,
        };
    }

    /**
     * Detect capabilities, run all migration sections, and run integrity checks.
     * Extracted so both single-tenant and central modes share the same logic.
     */
    private function runAllSections(): void
    {
        $caps = $this->detectSourceCapabilities();
        $this->logInfo('Source capabilities detected', $caps);

        $sections = [
            'Reference Data (Types, Destinations, Currency)' => fn () => $this->migrateReferenceData(),
            'Tax Settings (Statutes, Rates, Filters)' => fn () => $this->migrateTaxSettings(),
            'Interest Rates' => fn () => $this->migrateInterestRates(),
            'Discounts' => fn () => $this->migrateDiscounts(),
            'Users' => fn () => $this->migrateUsers(),
            'Properties' => fn () => $this->migratePredios($caps),
            'Property Owners' => fn () => $this->migratePropietarios($caps),
            'Property Records' => fn () => $this->migratePropertyRecords($caps),
            'Property Destination Enrichment' => fn () => $this->enrichPropertyRecordDestinations($caps),
            'Invoices' => fn () => $this->migrateInvoices(),
            'Persuasive Invoices' => fn () => $this->migratePersuasiveInvoices(),
            'Payments' => fn () => $this->migratePaymentTransactions(),
            'Account Statements' => fn () => $this->migrateAccountStatements(),
            'Clearance Certificates and Forgiveness' => function () {
                $this->migrateClearanceCertificates();
                $this->migrateForgiveness();
            },
            'Legacy Exemptions (Financiero)' => fn () => $this->migrateLegacyExemptions(),
            'Import Results' => fn () => $this->migrateImportResults(),
            'Payroll' => fn () => $this->migratePayrollSheets(),
        ];

        $this->sectionFailed = false;

        foreach ($sections as $label => $fn) {
            $this->runSection($label, $fn);

            if ($this->sectionFailed && ! $this->option('continue-on-error')) {
                $this->error("Stopping after the failed section '{$label}': later sections depend on it. Fix it and re-run, or pass --continue-on-error.");

                return;
            }
        }

        $this->runIntegrityChecks();
    }

    // ═══════════════════════════════════════════════════════════════════════
    // SETUP
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Wire the `dfu_source` connection and prove it points at a v0.1 tenant
     * database. Returns false (after printing why) instead of exiting, so callers
     * can validate the source before they touch any target database.
     */
    private function configureSourceConnection(): bool
    {
        $driver = $this->option('source-driver') ?? 'mysql';

        if (! $this->option('source-db')) {
            $this->error('--source-db is required.');

            return false;
        }

        if ($driver !== 'sqlite' && ! $this->option('source-user')) {
            $this->error('--source-user is required.');

            return false;
        }

        $config = $this->sourceConnectionConfig((string) $this->option('source-db'));

        config(['database.connections.'.$this->src => $config]);

        try {
            DB::connection($this->src)->getPdo();
            $this->info("✓ Connected to source DB: {$this->option('source-db')}");
        } catch (Throwable $e) {
            $this->error("✗ Cannot connect to source DB: {$e->getMessage()}");

            return false;
        }

        if (! $this->sourceHasTable('predios')) {
            $this->error("✗ {$this->option('source-db')} does not look like a v0.1 tenant database (no 'predios' table).");

            return false;
        }

        return true;
    }

    private function ensureMigrationLogTable(): void
    {
        if (Schema::hasTable('dfu_migration_log')) {
            // Logs created by earlier versions of the command (or by migrate:dfu-agreements) lack the run id.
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

        $this->info('✓ Created dfu_migration_log table.');
    }

    /**
     * Detect which optional columns exist in the source schema.
     * This handles tenant-specific drift where not all migrations were applied.
     */
    private function detectSourceCapabilities(): array
    {
        $src = $this->src;
        $checkCol = fn (string $table, string $col) => DB::connection($src)->getSchemaBuilder()->hasColumn($table, $col);

        return [
            'estatutos.norma_ambiental' => $checkCol('estatutos', 'norma_ambiental'),
            'estatutos.norma_bomberil' => $checkCol('estatutos', 'norma_bomberil'),
            'estatutos.norma_ambiental_tasa' => $checkCol('estatutos', 'norma_ambiental_tasa'),
            'estatutos.norma_bomberil_tasa' => $checkCol('estatutos', 'norma_bomberil_tasa'),
            'estatutos.intereses_bomberil' => $checkCol('estatutos', 'intereses_bomberil'),
            'estatutos.redondeo_miles' => $checkCol('estatutos', 'redondeo_miles'),
            'predio_informacions.matricula_inmobiliaria' => $checkCol('predio_informacions', 'matricula_inmobiliaria'),
            'predio_propietarios.vigencia_anio' => $checkCol('predio_propietarios', 'vigencia_anio'),
            'prescripcions.data' => $checkCol('prescripcions', 'data'),
            'informacion_ant_exists' => DB::connection($src)->getSchemaBuilder()->hasTable('informacion_ant'),
            'ccpet_adiciones_exists' => DB::connection($src)->getSchemaBuilder()->hasTable('ccpet_adiciones'),
            'predios.cancelado' => $checkCol('predios', 'cancelado'),
            'predio_avaluos.cancelado' => $checkCol('predio_avaluos', 'cancelado'),
            'codigo_destino_economicos.destino_economico_id' => $checkCol('codigo_destino_economicos', 'destino_economico_id'),
        ];
    }

    // ═══════════════════════════════════════════════════════════════════════
    // REFERENCE DATA
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateReferenceData(): void
    {
        $this->migratePropertyTypes();
        $this->migrateEconomicDestinations();
        $this->migrateCurrencyUnits();
    }

    private function migratePropertyTypes(): void
    {
        $this->info('  → Migrating property types...');
        $rows = DB::connection($this->src)->table('predio_tipos')->get();
        $count = 0;

        foreach ($rows as $row) {
            if (! $this->dryRun) {
                DB::table('property_types')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'name' => $row->nombre,
                        'code' => $row->codigo,
                        'is_active' => (LegacyTimestamps::event($row->deleted_at, false)) === null,
                        'deleted_at' => null,
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                    ]
                );
            }
            $count++;
        }

        $this->recordStat('property_types', $count);
        $this->info("    ✓ {$count} property types");
    }

    private function migrateEconomicDestinations(): void
    {
        $this->info('  → Migrating economic destinations...');

        // Destinations
        $destinations = DB::connection($this->src)->table('destino_economicos')->get();
        foreach ($destinations as $row) {
            if (! $this->dryRun) {
                DB::table('property_tax_economic_destinations')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'name' => $row->nombre,
                        'deleted_at' => LegacyTimestamps::event($row->deleted_at, false),
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                    ]
                );
            }
        }
        $this->recordStat('property_tax_economic_destinations', count($destinations));
    }

    private function migrateCurrencyUnits(): void
    {
        $this->info('  → Migrating currency units...');

        // Units
        $units = DB::connection($this->src)->table('unidad_monetarias')->get();
        foreach ($units as $row) {
            if (! $this->dryRun) {
                DB::table('fiscal_units')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'name' => $row->nombre,
                        'is_active' => (LegacyTimestamps::event($row->deleted_at, false)) === null,
                        'deleted_at' => null,
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                    ]
                );
            }
        }

        // Unit values (vigencias)
        $values = DB::connection($this->src)->table('vigencia_unidad_monetarias')->get();
        foreach ($values as $row) {
            if (! $this->dryRun) {
                DB::table('fiscal_unit_values')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'value' => $row->valor,
                        'applies_in_year' => $row->vigencia,
                        'unit_id' => $row->unidad_monetaria_id,
                        'is_active' => (LegacyTimestamps::event($row->deleted_at, false)) === null,
                        'deleted_at' => null,
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                    ]
                );
            }
        }

        // Ranges (rango_avaluos → fiscal_unit_ranges)
        $ranges = DB::connection($this->src)->table('rango_avaluos')->get();
        foreach ($ranges as $row) {
            if (! $this->dryRun) {
                DB::table('fiscal_unit_ranges')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'name' => null, // v0.1 has no name field
                        'start' => $row->desde,
                        'end' => ($row->hasta == -1) ? null : $row->hasta,
                        'unit_id' => $row->unidad_monetaria_id,
                        'is_active' => (LegacyTimestamps::event($row->deleted_at, false)) === null,
                        'deleted_at' => null,
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                    ]
                );
            }
        }

        $this->recordStat('fiscal_units', count($units));
        $this->recordStat('fiscal_unit_values', count($values));
        $this->recordStat('fiscal_unit_ranges', count($ranges));
        $this->info('    ✓ '.count($units).' units, '.count($values).' values, '.count($ranges).' ranges');
    }

    // ═══════════════════════════════════════════════════════════════════════
    // INTEREST RATES
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateInterestRates(): void
    {
        $this->info('  → Migrating interest rates...');
        $rows = DB::connection($this->src)->table('interes')->get();
        $count = 0;

        foreach ($rows as $row) {
            if (! $this->dryRun) {
                DB::table('interest_rates')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'applies_in_year' => $row->vigencia,
                        'applies_in_month' => $row->mes,
                        'late_rate' => $row->moratorio,
                        'current_rate' => $row->corriente,
                        'is_active' => (LegacyTimestamps::event($row->deleted_at, false)) === null,
                        'deleted_at' => null,
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                    ]
                );
            }
            $count++;
        }

        $this->recordStat('interest_rates', $count);
        $this->info("    ✓ {$count} interest rates");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // INCENTIVE DISCOUNTS
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateDiscounts(): void
    {
        $this->info('  → Migrating descuentos → incentive + interest discounts...');
        $rows = DB::connection($this->src)->table('descuentos')->get();
        $incentiveCount = 0;
        $interestCount = 0;

        foreach ($rows as $row) {
            if (! $this->dryRun) {
                if ($row->es_nacional) {
                    // es_nacional=1: interest discount (Descuento::getDescuentoIntereses) — 'hasta' is the first year it is in force.
                    // Uses insertGetId (not the source `descuentos.id`): this table is also written by the
                    // bomberil desc_intereses_bomberil branch below via autoincrement, so pinning the source id
                    // here risks colliding with — and silently overwriting — an unrelated row from that branch.
                    // A re-run finds the row by the discount's own terms instead of adding another.
                    DB::table('property_tax_interest_discounts')->updateOrInsert(
                        [
                            'value' => $row->porcentaje,
                            'applies_from_year' => $row->hasta,
                            'applies_to_year' => null,
                        ],
                        [
                            'is_active' => (LegacyTimestamps::event($row->deleted_at, false)) === null,
                            'deleted_at' => null,
                            'created_at' => LegacyTimestamps::event($row->created_at),
                            'updated_at' => LegacyTimestamps::event($row->updated_at),
                        ]
                    );
                    $interestCount++;
                } else {
                    // es_nacional=0: incentive discount (Descuento::getDescuentoIncentivo) — 'hasta' is a month deadline
                    DB::table('property_tax_incentive_discounts')->updateOrInsert(
                        ['id' => $row->id],
                        [
                            'value' => $row->porcentaje,
                            'applies_from_month' => null,
                            'applies_to_month' => $row->hasta,
                            'applies_from_year' => null,
                            'applies_to_year' => null,
                            'is_active' => (LegacyTimestamps::event($row->deleted_at, false)) === null,
                            'deleted_at' => null,
                            'created_at' => LegacyTimestamps::event($row->created_at),
                            'updated_at' => LegacyTimestamps::event($row->updated_at),
                        ]
                    );
                    $incentiveCount++;
                }
            }
        }

        $this->recordStat('property_tax_incentive_discounts', $incentiveCount);
        $this->recordStat('property_tax_interest_discounts_from_descuentos', $interestCount);
        $this->info("    ✓ {$incentiveCount} incentive discounts, {$interestCount} interest discounts");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // TAX SETTINGS
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateTaxSettings(): void
    {
        $this->migrateStatutes();
        $this->ensurePropertyConceptForEveryStatute();
        $this->migrateRateSettingsFromStatutes();
        $this->migrateStratificacionRates();
        $this->attachAllStatuteLawCaps();
    }

    private function migrateStatutes(): void
    {
        $this->info('  → Migrating statutes...');
        $rows = DB::connection($this->src)->table('estatutos')->get();
        $count = 0;

        // v0.1 (Descuento::getLastDescuentoIncentivo, soft-deletes honored): statutes with
        // inicio_anio=0 charge interest from the month after the last incentive window closes.
        $lastIncentiveMonth = DB::connection($this->src)->table('descuentos')
            ->where('es_nacional', 0)
            ->whereNull('deleted_at')
            ->max('hasta');

        foreach ($rows as $row) {
            $startsAfterIncentiveWindow = ! ($row->inicio_anio ?? 1) && $lastIncentiveMonth !== null;
            if ($startsAfterIncentiveWindow && $lastIncentiveMonth >= 12) {
                $this->addWarning('estatutos', $row->id, "Incentive window ends in month {$lastIncentiveMonth}; interest start falls in the next year and was kept at month 1.");
                $startsAfterIncentiveWindow = false;
            }

            // Validate recibo_caja range
            $adminCharge = $row->recibo_caja;
            if ($adminCharge < 0 || $adminCharge > 1_000_000) {
                $this->addWarning('estatutos', $row->id, "recibo_caja value {$adminCharge} is anomalous");
            }

            if (! $this->dryRun) {
                DB::table('property_tax_statutes')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'name' => $row->nombre,
                        'applies_from_year' => $row->vigencia_desde,
                        'applies_to_year' => $row->vigencia_hasta,
                        'applies_from_month' => null,
                        'applies_to_month' => null,
                        'administrative_charge' => $adminCharge,
                        'has_incentive_discount_on_debt' => (bool) $row->descuento_incentivo_deuda,
                        'interest_start_month' => $startsAfterIncentiveWindow ? (int) $lastIncentiveMonth + 1 : 1,
                        'interest_start_year' => $startsAfterIncentiveWindow ? $row->vigencia_desde : null,
                        'round_to_thousands' => property_exists($row, 'redondeo_miles') ? (bool) $row->redondeo_miles : false,
                        'is_active' => (LegacyTimestamps::event($row->deleted_at, false)) === null,
                        'deleted_at' => null,
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                    ]
                );
            }
            $count++;
        }

        $this->recordStat('property_tax_statutes', $count);
        $this->info("    ✓ {$count} statutes");
    }

    /**
     * The calculation requires exactly one 'property' Concept per statute (bomberil and
     * ambiental hang off it), but v0.1 only has estratificaciones for some years, so a
     * statute without them would otherwise have no property Concept and every
     * calculation under it would fail. Rates are added later by the estratificacion pass.
     */
    private function ensurePropertyConceptForEveryStatute(): void
    {
        if ($this->dryRun) {
            return;
        }

        $sourceEstatutosById = DB::connection($this->src)->table('estatutos')->get()->keyBy('id');
        $cache = [];
        $createdCount = 0;

        foreach (DB::table('property_tax_statutes')->whereNull('deleted_at')->get() as $statute) {
            $this->findOrCreatePropertyConcept(
                $statute,
                $sourceEstatutosById,
                $cache,
                $statute->created_at ?? now(),
                $statute->updated_at ?? now(),
                $createdCount,
            );
        }
    }

    private function migrateRateSettingsFromStatutes(): void
    {
        $this->info('  → Migrating rate settings from estatutos...');
        $caps = $this->detectSourceCapabilities();
        $estatutos = DB::connection($this->src)->table('estatutos')->whereNull('deleted_at')->get();
        $rateCount = 0;

        // Preload all predio_tipo IDs for alumbrado filter generation
        $allPredioTipoIds = DB::connection($this->src)->table('predio_tipos')->whereNull('deleted_at')->pluck('id');
        $ruralPredioTipoIds = DB::connection($this->src)->table('predio_tipos')->whereNull('deleted_at')->where('codigo', '00')->pluck('id');
        $urbanPredioTipoIds = DB::connection($this->src)->table('predio_tipos')->whereNull('deleted_at')->where('codigo', '!=', '00')->pluck('id');

        foreach ($estatutos as $estatuto) {
            $createdAt = LegacyTimestamps::event($estatuto->created_at);
            $updatedAt = LegacyTimestamps::event($estatuto->updated_at);

            // ─── Fire department rate ─────────────────────────────────────
            if ($estatuto->bomberil) {
                $hasInterest = isset($estatuto->intereses_bomberil) ? (bool) $estatuto->intereses_bomberil : true;
                // desc_intereses_bomberil is a boolean gate in v0.1 (Liquidacion::calculate()
                // compares it `== 1`), not a discount percentage — the actual percentage always
                // comes from the shared descuento_intereses (descuentos.es_nacional=1 row),
                // already migrated by migrateDiscounts(). Only the flag propagates here; no
                // separate property_tax_interest_discounts row is created for it.
                $hasInterestDiscount = isset($estatuto->desc_intereses_bomberil) && $estatuto->desc_intereses_bomberil > 0;

                $fireDepartmentRateId = $this->insertConcept([
                    'type' => 'fire_department',
                    'value' => $estatuto->bomberil_tasa,
                    'min_value' => $estatuto->min_bomberil ?? null,
                    'divisor' => ($estatuto->bomberil_tarifa ?? false) ? 1000 : 100,
                    'applies_from_year' => $estatuto->vigencia_desde,
                    'applies_to_year' => $estatuto->vigencia_hasta,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => false,
                    'has_interest' => $hasInterest,
                    'has_interest_discount' => $hasInterestDiscount,
                    'statute_id' => $estatuto->id,
                    'parent_concept_id' => null,
                    'parent_concept_type' => ($estatuto->bomberil_predial ?? false) ? 'property' : null,
                    'deleted_at' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                ]);
                $rateCount++;

                // Attach norma cap for fire_department if applicable
                if (($caps['estatutos.norma_bomberil'] ?? false) && ($estatuto->norma_bomberil ?? false)) {
                    $this->attachLegacyNormCap(
                        $fireDepartmentRateId,
                        true,
                        (float) $estatuto->norma_bomberil_tasa,
                        $createdAt,
                        $updatedAt,
                    );
                }
            }

            // ─── Environmental rate ───────────────────────────────────────
            if ($estatuto->ambiental) {
                $hasInterestDiscount = isset($estatuto->desc_intereses_ambiental) && $estatuto->desc_intereses_ambiental > 0;

                $environmentalRateId = $this->insertConcept([
                    'type' => 'environmental',
                    'value' => $estatuto->ambiental_tasa,
                    'min_value' => null,
                    'divisor' => ($estatuto->ambiental_tarifa ?? false) ? 1000 : 100,
                    'applies_from_year' => $estatuto->vigencia_desde,
                    'applies_to_year' => $estatuto->vigencia_hasta,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => false,
                    'has_interest' => true,
                    'has_interest_discount' => $hasInterestDiscount,
                    'statute_id' => $estatuto->id,
                    'parent_concept_id' => null,
                    'parent_concept_type' => ($estatuto->ambiental_predial ?? false) ? 'property' : null,
                    'deleted_at' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                ]);
                $rateCount++;

                // Attach norma cap for environmental if applicable
                if (($caps['estatutos.norma_ambiental'] ?? false) && ($estatuto->norma_ambiental ?? false)) {
                    $this->attachLegacyNormCap(
                        $environmentalRateId,
                        true,
                        (float) $estatuto->norma_ambiental_tasa,
                        $createdAt,
                        $updatedAt,
                    );
                }
            }

            // ─── Street lighting rate ─────────────────────────────────────
            if ($estatuto->alumbrado) {
                $streetLightingRateId = $this->insertConcept([
                    'type' => 'street_lighting',
                    'value' => $estatuto->alumbrado_tasa,
                    'min_value' => null,
                    'divisor' => ($estatuto->alumbrado_tarifa ?? false) ? 1000 : 100,
                    'applies_from_year' => $estatuto->vigencia_desde,
                    'applies_to_year' => $estatuto->vigencia_hasta,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => false,
                    'has_interest' => false,
                    'has_interest_discount' => false,
                    'statute_id' => $estatuto->id,
                    'parent_concept_id' => null,
                    'deleted_at' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                ]);
                $rateCount++;

                // Add property_type filter for alumbrado_urbano/alumbrado_rural flags
                if ($streetLightingRateId !== null && ! $this->dryRun) {
                    // v0.1 charges alumbrado only where the rural/urban flag matches the property, so a
                    // missing flag means "no" and a statute with both off charges nobody. Both off needs a
                    // filter too (an empty list matches nothing); without one everybody would be charged.
                    if (array_key_exists('alumbrado_urbano', (array) $estatuto) && array_key_exists('alumbrado_rural', (array) $estatuto)) {
                        $applicable = collect();
                        if ($estatuto->alumbrado_rural) {
                            $applicable = $applicable->merge($ruralPredioTipoIds);
                        }
                        if ($estatuto->alumbrado_urbano) {
                            $applicable = $applicable->merge($urbanPredioTipoIds);
                        }

                        $streetLightingConceptRateId = DB::table('property_tax_concept_rates')
                            ->where('concept_id', $streetLightingRateId)
                            ->value('id');

                        // A re-run must converge: drop the property-type filter a previous run attached before
                        // deciding whether the statute's current flags still need one.
                        if ($streetLightingConceptRateId !== null) {
                            DB::table('property_tax_concept_rate_applied_filters')
                                ->where('concept_rate_id', $streetLightingConceptRateId)
                                ->whereIn('concept_rate_filter_id', DB::table('property_tax_concept_rate_filters')->where('type', 'property_type_matches')->select('id'))
                                ->delete();
                        }

                        // Only add filter when NOT all types are covered (partial coverage)
                        if ($applicable->count() < $allPredioTipoIds->count()) {
                            $alumbradoFilterId = $this->findOrCreateFilter(
                                'property_type_matches',
                                $applicable->unique()->values()->all(),
                                $createdAt,
                                $updatedAt
                            );
                            if ($streetLightingConceptRateId !== null) {
                                $this->attachFilterToRate($alumbradoFilterId, $streetLightingConceptRateId);
                            }
                        }
                    }
                }
            }
        }

        $this->recordStat('property_tax_concepts_from_estatutos', $rateCount);
        $this->info("    ✓ {$rateCount} rate settings");
    }

    private function migrateStratificacionRates(): void
    {
        $this->info('  → Migrating estratificaciones as consolidated rate settings + filters...');

        /**
         * v0.1 estratificaciones: each row = (vigencia, predio_tipo, destino_eco, tarifa_type, tarifa_id, tasa)
         * tarifa_type determines filter type:
         *   PredioEstrato  → stratum_matches filter (grouped by tasa — each distinct tasa = one concept rate)
         *   RangoAvaluo    → appraisal_in_fiscal_unit_range filter (grouped by tarifa_id)
         *
         * Consolidation: group by (predio_tipo, destino, tarifa fingerprint, statute_id) across vigencias.
         * All vigencias sharing the same rate+statute collapse into one concept rate spanning
         * min→max vigencia. Every bucket for a given statute shares the same single 'property'
         * type Concept (one per statute, found-or-created below) — the buckets only ever differ
         * by ConceptRate (value/filters), matching PropertyTaxCalculationContextResolver's
         * expectation of exactly one applicable 'property' concept per record.
         */
        $estratificaciones = DB::connection($this->src)
            ->table('estratificacions')
            ->whereNull('deleted_at')
            ->orderBy('vigencia')
            ->orderBy('predio_tipo_id')
            ->orderBy('destino_economico_id')
            ->get();

        // v0.1's minimum predial floor (estatutos.min_predial) has no v0.2 equivalent on
        // property_tax_statutes — it lives on the property Concept's min_value instead,
        // same as bomberil already reads min_bomberil in migrateRateSettingsFromStatutes().
        $sourceEstatutosById = DB::connection($this->src)->table('estatutos')->get()->keyBy('id');

        $rateCount = 0;
        $conceptCount = 0;
        $filterCount = 0;
        $skipCount = 0;

        // Cache: statute_id → the single 'property' type concept id for that statute.
        $propertyConceptByStatute = [];

        // Step 1: group each row into its (predio_tipo, destino, fingerprint, statute) bucket
        $consolidationBuckets = [];
        foreach ($estratificaciones as $e) {
            $filterType = $this->resolveFilterType($e->tarifa_type);
            if (! $filterType) {
                $skipCount++;

                continue;
            }

            $statute = $this->statuteForYear((int) $e->vigencia);
            if (! $statute) {
                $skipCount++;

                continue;
            }

            // Fingerprint distinguishes by tarifa_id for RangoAvaluo and by tasa for PredioEstrato
            $fingerprint = $filterType === 'appraisal_in_fiscal_unit_range'
                ? "range_{$e->tarifa_id}_{$e->tasa}"
                : "tasa_{$e->tasa}";

            $bucketKey = "{$e->predio_tipo_id}|{$e->destino_economico_id}|{$filterType}|{$fingerprint}|{$statute->id}";

            if (! isset($consolidationBuckets[$bucketKey])) {
                $consolidationBuckets[$bucketKey] = [
                    'filterType' => $filterType,
                    'statute' => $statute,
                    'predio_tipo_id' => $e->predio_tipo_id,
                    'destino_economico_id' => $e->destino_economico_id,
                    'tasa' => $e->tasa,
                    'fingerprint' => $fingerprint,
                    'vigencias' => [],
                    'rows' => [],
                    'created_at' => LegacyTimestamps::event($e->created_at),
                    'updated_at' => LegacyTimestamps::event($e->updated_at),
                ];
            }

            $consolidationBuckets[$bucketKey]['vigencias'][] = (int) $e->vigencia;
            $consolidationBuckets[$bucketKey]['rows'][] = $e;
        }

        // Step 2: create one rate_setting per bucket
        foreach ($consolidationBuckets as $bucket) {
            if ($this->dryRun) {
                $rateCount++;

                continue;
            }

            $vigencias = $bucket['vigencias'];
            sort($vigencias);
            $minVigencia = $vigencias[0];
            $maxVigencia = end($vigencias);

            $filterType = $bucket['filterType'];
            $first = $bucket['rows'][0];
            $createdAt = $bucket['created_at'];
            $updatedAt = $bucket['updated_at'];

            // Build the filter values for this bucket
            if ($filterType === 'appraisal_in_fiscal_unit_range') {
                $filterValues = [$first->tarifa_id];
            } else {
                // PredioEstrato: collect all distinct strata in this bucket (may span multiple vigencias)
                $filterValues = collect($bucket['rows'])
                    ->map(fn ($e) => $this->resolveFilterValue($filterType, $e))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
            }

            // Create or reuse the primary filter
            $filterId = $this->findOrCreateFilter($filterType, $filterValues, $createdAt, $updatedAt);
            $propTypeFilterId = $this->findOrCreateFilter('property_type_matches', [$bucket['predio_tipo_id']], $createdAt, $updatedAt);
            $ecoFilterId = $this->findOrCreateFilter('economic_destination_matches', [$bucket['destino_economico_id']], $createdAt, $updatedAt);

            // One 'property' Concept per statute — shared across every bucket for that statute.
            $conceptId = $this->findOrCreatePropertyConcept(
                $bucket['statute'],
                $sourceEstatutosById,
                $propertyConceptByStatute,
                $createdAt,
                $updatedAt,
                $conceptCount,
            );

            // Idempotency: find an existing concept rate under this concept that already has
            // these exact three filters attached.
            $filterIdsSorted = collect([$filterId, $propTypeFilterId, $ecoFilterId])->sort()->values()->all();
            $conceptRateId = null;

            $candidateIds = DB::table('property_tax_concept_rates')
                ->where('concept_id', $conceptId)
                ->where('value', $bucket['tasa'])
                ->where('applies_from_year', $minVigencia)
                ->where('applies_to_year', $maxVigencia)
                ->pluck('id');

            foreach ($candidateIds as $candidateId) {
                $existingFilterIds = DB::table('property_tax_concept_rate_applied_filters')
                    ->where('concept_rate_id', $candidateId)
                    ->pluck('concept_rate_filter_id')
                    ->sort()
                    ->values()
                    ->all();

                if ($existingFilterIds === $filterIdsSorted) {
                    $conceptRateId = $candidateId;
                    break;
                }
            }

            if ($conceptRateId === null) {
                $conceptRateId = DB::table('property_tax_concept_rates')->insertGetId([
                    'value' => $bucket['tasa'],
                    'divisor' => 1000,
                    'applies_from_year' => $minVigencia,
                    'applies_to_year' => $maxVigencia,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'concept_id' => $conceptId,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                ]);
                $rateCount++;
            }

            // Attach all three filters, scoped to this concept rate
            foreach ([$filterId, $propTypeFilterId, $ecoFilterId] as $attachedFilterId) {
                $this->attachFilterToRate($attachedFilterId, $conceptRateId);
            }
            $filterCount += 3;
        }

        $this->recordStat('estratificacion_property_concepts', $conceptCount);
        $this->recordStat('estratificacion_rate_settings', $rateCount);
        $this->recordStat('estratificacion_filters', $filterCount);
        $this->recordStat('estratificacion_skipped', $skipCount);
        $this->info("    ✓ {$conceptCount} property concepts, {$rateCount} consolidated rate settings, {$filterCount} filter attachments, {$skipCount} skipped");
    }

    /**
     * Find or create the single 'property' type Concept for a statute. All estratificacion
     * buckets belonging to the same statute share this one Concept — they only ever differ
     * by ConceptRate (value/years/filters), since PropertyTaxCalculationContextResolver
     * expects exactly one applicable 'property' concept per record per fiscal year.
     *
     * @param  array<int, int>  $cache  statute_id → concept_id, memoized across the run
     */
    private function findOrCreatePropertyConcept(
        object $statute,
        Collection $sourceEstatutosById,
        array &$cache,
        mixed $createdAt,
        mixed $updatedAt,
        int &$createdCount,
    ): int {
        if (isset($cache[$statute->id])) {
            return $cache[$statute->id];
        }

        $existing = DB::table('property_tax_concepts')
            ->where('type', 'property')
            ->where('statute_id', $statute->id)
            ->value('id');

        if ($existing !== null) {
            return $cache[$statute->id] = $existing;
        }

        $sourceEstatuto = $sourceEstatutosById->get($statute->id);

        $conceptId = DB::table('property_tax_concepts')->insertGetId([
            'type' => 'property',
            'min_value' => $sourceEstatuto->min_predial ?? null,
            'has_incentive_discount' => true,
            'has_interest' => true,
            'has_interest_discount' => true,
            'statute_id' => $statute->id,
            'parent_concept_id' => null,
            'parent_concept_type' => null,
            'deleted_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);
        $createdCount++;

        return $cache[$statute->id] = $conceptId;
    }

    // ═══════════════════════════════════════════════════════════════════════
    // USERS
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateUsers(): void
    {
        $this->info('  → Migrating users → office_users...');
        $users = DB::connection($this->src)->table('users')->get();
        $count = 0;

        foreach ($users as $user) {
            $ulid = $this->stableId('office_users', ['username' => $user->username]);
            $this->userIdMap[(string) $user->id] = $ulid;

            if (! $this->dryRun) {
                DB::table('office_users')->updateOrInsert(
                    ['username' => $user->username],
                    [
                        'id' => $ulid,
                        'username' => $user->username,
                        'name' => $user->name,
                        'password' => null,
                        'email' => null,
                        'phone_number' => null,
                        'address' => null,
                        'last_login_at' => LegacyTimestamps::event($user->last_login_at, false),
                        'email_verified_at' => null,
                        'created_at' => LegacyTimestamps::event($user->created_at),
                        'updated_at' => LegacyTimestamps::event($user->updated_at),
                    ]
                );

                $this->grantFullAccess($ulid);
            }
            $count++;
        }

        $this->recordStat('office_users', $count);
        $this->info("    ✓ {$count} users migrated");
    }

    /**
     * v0.1 has no roles to import, and every v0.1 staff user could do
     * everything, so imported users become super admins; tenants restrict
     * them from the Private UI afterwards.
     */
    private function grantFullAccess(string $userId): void
    {
        $this->superAdminRoleId ??= DB::table('roles')
            ->where('name', RoleName::SuperAdmin->value)
            ->where('guard_name', 'office')
            ->value('id') ?? false;

        if ($this->superAdminRoleId === false) {
            $this->addWarning('users', $userId, 'super_admin role not found in the tenant database; run office:sync-permissions');

            return;
        }

        DB::table('model_has_roles')->insertOrIgnore([
            'role_id' => $this->superAdminRoleId,
            'model_type' => (new OfficeUser)->getMorphClass(),
            'model_id' => $userId,
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // PROPERTIES
    // ═══════════════════════════════════════════════════════════════════════

    private function migratePredios(array $caps): void
    {
        $this->info('  → Migrating predios → properties...');

        $predios = DB::connection($this->src)->table('predios')->get();

        // Track duplicates for cadastral_code
        $seenCodes = [];
        $count = 0;
        $skipCount = 0;

        foreach ($predios as $predio) {
            $cadastralCode = $predio->codigo_catastro;

            // Handle cancelado → deleted_at
            $deletedAt = LegacyTimestamps::event($predio->deleted_at, false);
            if (! $deletedAt && isset($predio->cancelado) && $predio->cancelado) {
                $deletedAt = LegacyTimestamps::event($predio->updated_at ?? $predio->created_at);
                $this->addWarning('predios', $predio->id, "cancelado=1 without deleted_at; setting deleted_at={$deletedAt}");
            }

            // Handle duplicate cadastral codes (v0.1 unique key allows duplicates when soft-deleted)
            if (isset($seenCodes[$cadastralCode]) && ! $deletedAt) {
                // Check if this duplicate has any data — empty bulk-import shells are silently skipped
                $hasData = DB::connection($this->src)->table('predio_informacions')
                    ->where('predio_id', $predio->id)->exists()
                    || DB::connection($this->src)->table('predio_avaluos')
                        ->where('predio_id', $predio->id)->exists();

                if ($hasData) {
                    $this->addWarning('predios', $predio->id,
                        "Duplicate active cadastral_code={$cadastralCode} with data; skipping duplicate.");
                }
                // Always skip the duplicate — first-seen wins, but map this ID to the winner
                // so invoices/statements referencing this predio_id still resolve to the property.
                $winnerUlid = DB::table('properties')->where('cadastral_code', $cadastralCode)->value('id');
                if ($winnerUlid) {
                    $this->predioIdMap[(string) $predio->id] = $winnerUlid;
                }
                $skipCount++;

                continue;
            }
            if (! isset($seenCodes[$cadastralCode])) {
                $seenCodes[$cadastralCode] = $predio->id;
            }

            // Get matricula from predio_informacion if capability exists
            $matricula = null;
            if ($caps['predio_informacions.matricula_inmobiliaria']) {
                $latestInfo = DB::connection($this->src)
                    ->table('predio_informacions')
                    ->where('predio_id', $predio->id)
                    ->whereNull('deleted_at')
                    ->orderByDesc('created_at')
                    ->value('matricula_inmobiliaria');
                $matricula = $latestInfo;
            }

            $ulid = $this->stableId('properties', ['cadastral_code' => $cadastralCode]);
            $this->predioIdMap[(string) $predio->id] = $ulid;

            if (! $this->dryRun) {
                DB::table('properties')->updateOrInsert(
                    ['cadastral_code' => $cadastralCode],
                    [
                        'id' => $ulid,
                        'cadastral_code' => $cadastralCode,
                        'registration_number' => $matricula,
                        'deleted_at' => $deletedAt,
                        'created_at' => LegacyTimestamps::event($predio->created_at),
                        'updated_at' => LegacyTimestamps::event($predio->updated_at),
                    ]
                );
            }
            $count++;
        }

        $this->recordStat('properties', $count);
        $this->recordStat('properties_skipped', $skipCount);
        $this->info("    ✓ {$count} properties ({$skipCount} duplicates skipped)");
    }

    private function migratePropietarios(array $caps): void
    {
        $this->info('  → Migrating predio_propietarios → property_owners...');
        $count = 0;
        $skipCount = 0;

        $propietariosQuery = DB::connection($this->src)
            ->table('predio_propietarios')
            ->orderBy('predio_id');

        if ($caps['predio_propietarios.vigencia_anio']) {
            $propietariosQuery->orderBy('vigencia_anio', 'asc');
        }

        // Owners have no legacy id to key on and nothing references them, so a re-run replaces
        // each property's owners once (a property's rows can span several chunks).
        $replacedProperties = [];

        $propietariosQuery->chunk($this->batchSize, function ($propietarios) use (&$count, &$skipCount, &$replacedProperties) {
            $inserts = [];

            // Load main_propietario for referenced predios
            $predioIds = $propietarios->pluck('predio_id')->unique()->values();
            $predioMainMap = DB::connection($this->src)
                ->table('predios')
                ->whereIn('id', $predioIds)
                ->pluck('main_propietario', 'id');

            foreach ($propietarios as $row) {
                $propertyUlid = $this->predioIdMap[(string) $row->predio_id] ?? null;

                if (! $propertyUlid) {
                    $this->addWarning('predio_propietarios', $row->id,
                        "No mapped property for predio_id={$row->predio_id}; skipping.");
                    $skipCount++;

                    continue;
                }

                $deletedAt = LegacyTimestamps::event($row->deleted_at, false);
                if (! $deletedAt && isset($row->cancelado) && $row->cancelado) {
                    $deletedAt = LegacyTimestamps::event($row->updated_at);
                }

                $mainPropietario = $predioMainMap[$row->predio_id] ?? 1;
                $isMain = ((int) $row->orden === (int) $mainPropietario);

                // Derive fiscal_year from created_at
                $fiscalYear = $row->created_at
                    ? Carbon::parse($row->created_at)->year
                    : now()->year;

                $inserts[] = [
                    'id' => $this->ulid(),
                    'fiscal_year' => $fiscalYear,
                    'name' => $row->nombre_propietario,
                    'identification_type' => $this->mapTipoDocumento($row->tipo_documento),
                    'identification_number' => $row->documento,
                    'order' => $row->orden,
                    'total' => null, // computed separately
                    'is_main' => $isMain,
                    'property_id' => $propertyUlid,
                    'deleted_at' => $deletedAt,
                    'created_at' => LegacyTimestamps::businessDate($row->created_at),
                    'updated_at' => LegacyTimestamps::event($row->updated_at),
                ];
                $count++;
            }

            if (! $this->dryRun && count($inserts)) {
                $unreplaced = array_values(array_diff(array_unique(array_column($inserts, 'property_id')), array_keys($replacedProperties)));
                DB::table('property_owners')->whereIn('property_id', $unreplaced)->delete();
                $replacedProperties += array_fill_keys($unreplaced, true);

                DB::table('property_owners')->insert($inserts);
            }
        });

        if ($this->unknownDocumentTypes !== []) {
            $this->addWarning('predio_propietarios', 0, 'owner(s) with a document type v0.2 does not know were saved as unknown (x): '.collect($this->unknownDocumentTypes)->map(fn ($owners, $type) => "{$type} x{$owners}")->implode(', '));
            $this->unknownDocumentTypes = [];
        }

        $this->recordStat('property_owners', $count);
        $this->info("    ✓ {$count} property owners ({$skipCount} skipped)");
    }

    private function migratePropertyRecords(array $caps): void
    {
        $this->info('  → Migrating predio_avaluos + predio_informacions → property_records...');
        $this->recordOccurrences = [];
        $count = 0;
        $skipCount = 0;
        $warnCount = 0;

        // Preload full IGAC economic destination code lookup (small table; load once)
        $ecoCodeMap = DB::connection($this->src)
            ->table('codigo_destino_economicos')
            ->get()
            ->keyBy('id');

        // Preload code → destino_economico_id mapping when the column is available
        $ecoDestIdMap = ($caps['codigo_destino_economicos.destino_economico_id'] ?? false)
            ? $this->economicDestinationIdsByCode()
            : [];

        $typeIdsByCode = DB::table('property_types')->pluck('id', 'code')->map(fn ($id) => (int) $id)->all();
        $typeCodesById = array_flip($typeIdsByCode);
        $cadastralCodesByPropertyId = DB::table('properties')->pluck('cadastral_code', 'id')->all();
        $typeOverrides = 0;
        $sentinelRates = [];

        // Preload stratum lookup (small table; avoids N+1 inside the chunk loop)
        $estratoMap = DB::connection($this->src)
            ->table('predio_estratos')
            ->pluck('estrato', 'id');

        // Process in predio_id order for efficient informacion lookups
        DB::connection($this->src)
            ->table('predio_avaluos')
            ->orderBy('predio_id')
            ->orderBy('vigencia')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($avaluos) use (&$count, &$skipCount, &$warnCount, &$typeOverrides, &$sentinelRates, $ecoCodeMap, $ecoDestIdMap, $estratoMap, $typeIdsByCode, $typeCodesById, $cadastralCodesByPropertyId) {
                $predioIds = $avaluos->pluck('predio_id')->unique()->values();

                // Preload informaciones for these predios
                $informaciones = DB::connection($this->src)
                    ->table('predio_informacions')
                    ->whereIn('predio_id', $predioIds)
                    ->get()
                    ->groupBy('predio_id');

                $inserts = [];

                foreach ($avaluos as $avaluo) {
                    // Skip cancelled/deleted avaluos
                    if ($avaluo->deleted_at || ($avaluo->cancelado ?? false)) {
                        $skipCount++;

                        continue;
                    }

                    $propertyUlid = $this->predioIdMap[(string) $avaluo->predio_id] ?? null;
                    if (! $propertyUlid) {
                        $skipCount++;

                        continue;
                    }

                    if (isset($avaluo->tasa_por_mil) && (float) $avaluo->tasa_por_mil < 0) {
                        $sentinelRates[] = "#{$avaluo->id}/{$avaluo->vigencia}";
                        $warnCount++;
                    }

                    // Find appropriate informacion for this fiscal year
                    $yearEnd = Carbon::create($avaluo->vigencia)->endOfYear();
                    $predioInfos = $informaciones[(string) $avaluo->predio_id] ?? collect();

                    $info = $predioInfos
                        ->where('deleted_at', null)
                        ->filter(fn ($i) => $i->created_at && Carbon::parse($i->created_at)->lte($yearEnd))
                        ->sortByDesc('created_at')
                        ->first();

                    if (! $info) {
                        // Fall back: prefer oldest informacion from fiscal year onwards (not pre-dating the fiscal year),
                        // then oldest overall.
                        $yearStart = Carbon::create($avaluo->vigencia)->startOfYear();
                        $info = $predioInfos
                            ->where('deleted_at', null)
                            ->filter(fn ($i) => $i->created_at && Carbon::parse($i->created_at)->gte($yearStart))
                            ->sortBy('created_at')
                            ->first()
                            ?? $predioInfos->where('deleted_at', null)->sortBy('created_at')->first()
                            ?? $predioInfos->sortBy('created_at')->first();

                        if ($info) {
                            $this->logInfo("No informacion on/before {$yearEnd} for predio_id={$avaluo->predio_id}; using earliest from {$avaluo->vigencia} onwards.");
                        } else {
                            // No informacion at all — create a minimal record to preserve the avaluo data
                            $inserts[] = [
                                'id' => $this->ulid(),
                                'fiscal_year' => $avaluo->vigencia,
                                'address' => '',
                                'appraisal_value' => $avaluo->valor_avaluo,
                                'stratum' => null,
                                'hectares' => 0,
                                'square_meters' => 0,
                                'built_area' => 0,
                                'rate_per_mille' => isset($avaluo->tasa_por_mil) && (float) $avaluo->tasa_por_mil >= 0 ? (float) $avaluo->tasa_por_mil : null,
                                'property_id' => $propertyUlid,
                                'property_type_id' => $this->propertyTypeIdFromCadastralPrefix($propertyUlid, null, $typeIdsByCode, $typeCodesById, $cadastralCodesByPropertyId, $typeOverrides),
                                'economic_destination_code' => null,
                                'economic_destination_id' => null,
                                'paid_at' => null,
                                'deleted_at' => null,
                                'created_at' => LegacyTimestamps::event($avaluo->created_at),
                                'updated_at' => LegacyTimestamps::event($avaluo->updated_at),
                            ];
                            $count++;

                            continue;
                        }
                    }

                    $stratum = isset($info->predio_estrato_id)
                        ? ($estratoMap[$info->predio_estrato_id] ?? null)
                        : null;

                    $ecoCode = isset($info->codigo_destino_economico_id)
                        ? ($ecoCodeMap[$info->codigo_destino_economico_id] ?? null)
                        : null;
                    $ecoCodeLetter = $ecoCode?->codigo ?? null;
                    $ecoDestId = $ecoCodeLetter !== null ? ($ecoDestIdMap[$ecoCodeLetter] ?? null) : null;

                    $inserts[] = [
                        'id' => $this->ulid(),
                        'fiscal_year' => $avaluo->vigencia,
                        'address' => $info->direccion,
                        'appraisal_value' => $avaluo->valor_avaluo,
                        'stratum' => $stratum,
                        'hectares' => $info->hectareas,
                        'square_meters' => $info->metros_cuadrados,
                        'built_area' => $info->area_construida,
                        'rate_per_mille' => isset($avaluo->tasa_por_mil) && (float) $avaluo->tasa_por_mil >= 0 ? (float) $avaluo->tasa_por_mil : null,
                        'property_id' => $propertyUlid,
                        'property_type_id' => $this->propertyTypeIdFromCadastralPrefix($propertyUlid, $info->predio_tipo_id, $typeIdsByCode, $typeCodesById, $cadastralCodesByPropertyId, $typeOverrides),
                        'economic_destination_code' => $ecoCodeLetter,
                        'economic_destination_id' => $ecoDestId,
                        'paid_at' => ($avaluo->pagado ?? false) ? (LegacyTimestamps::event($avaluo->updated_at)) : null,
                        'deleted_at' => null,
                        'created_at' => LegacyTimestamps::event($avaluo->created_at),
                        'updated_at' => LegacyTimestamps::event($avaluo->updated_at),
                    ];
                    $count++;
                }

                if (! $this->dryRun && count($inserts)) {
                    $rows = $this->withExistingRecordIds($inserts);
                    DB::table('property_records')->upsert($rows, ['id'], array_keys(Arr::except($rows[0], 'id')));
                }
            });

        if ($sentinelRates !== []) {
            $this->addWarning('predio_avaluos', 0, count($sentinelRates).' avaluo(s) with the sentinel tasa_por_mil=-1 (v0.1 had no rate for them); migrated without a rate. First (avaluo id/year): '.implode(', ', array_slice($sentinelRates, 0, 20)));
        }

        if ($typeOverrides > 0) {
            $this->addWarning('predio_informacions', 0, "{$typeOverrides} record(s) were typed rural or urban opposite to their cadastral code prefix; the type named by the prefix was used, as v0.1 did");
        }

        $this->recordStat('property_records', $count);
        $this->recordStat('property_records_skipped', $skipCount);
        $this->recordStat('property_records_warnings', $warnCount);
        $this->info("    ✓ {$count} property records ({$skipCount} skipped, {$warnCount} warnings)");
    }

    /**
     * v0.1 decided whether a property is rural or urban from the first two digits of its cadastral
     * code ('00' is rural), not from the type typed on the informacion row, which sometimes says
     * the opposite. A property type's `code` is that same prefix, so a record whose recorded type
     * crosses the rural/urban line gets the type its prefix names. A disagreement inside the urban
     * classes (Urbano 2 vs Urbano 3 ...) is left as recorded.
     *
     * @param  array<string, int>  $typeIdsByCode
     * @param  array<string, string>  $cadastralCodesByPropertyId
     * @param  array<int, string>  $typeCodesById
     */
    private function propertyTypeIdFromCadastralPrefix(string $propertyId, mixed $recordedTypeId, array $typeIdsByCode, array $typeCodesById, array $cadastralCodesByPropertyId, int &$overridden): mixed
    {
        $prefix = substr((string) ($cadastralCodesByPropertyId[$propertyId] ?? ''), 0, 2);
        $derived = $typeIdsByCode[$prefix] ?? null;

        if ($derived === null) {
            return $recordedTypeId;
        }

        if ($recordedTypeId === null) {
            return $derived;
        }

        $recordedIsRural = ($typeCodesById[(int) $recordedTypeId] ?? null) === '00';

        if ($recordedIsRural === ($prefix === '00')) {
            return $recordedTypeId;
        }

        $overridden++;

        return $derived;
    }

    /**
     * Point each record at the row a previous run already created for the same
     * property and fiscal year (the n-th avaluo of a year takes the n-th existing
     * row), so a re-run updates records in place and keeps assessments attached.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function withExistingRecordIds(array $rows): array
    {
        $existing = DB::table('property_records')
            ->whereIn('property_id', array_unique(array_column($rows, 'property_id')))
            ->orderBy('id')
            ->get(['id', 'property_id', 'fiscal_year'])
            ->groupBy(fn (object $record) => $record->property_id.'|'.$record->fiscal_year)
            ->map(fn (Collection $records) => $records->pluck('id')->all());

        foreach ($rows as &$row) {
            $key = $row['property_id'].'|'.$row['fiscal_year'];
            $occurrence = $this->recordOccurrences[$key] ?? 0;
            $row['id'] = $existing[$key][$occurrence] ?? $row['id'];
            $this->recordOccurrences[$key] = $occurrence + 1;
        }

        return $rows;
    }

    /**
     * IGAC destination code => economic destination id. A blank code means the property has no
     * destination (v0.1 skipped it), so it must not be mapped to one.
     *
     * @return array<string, int>
     */
    private function economicDestinationIdsByCode(): array
    {
        return DB::connection($this->src)
            ->table('codigo_destino_economicos')
            ->whereNotNull('destino_economico_id')
            ->get(['codigo', 'destino_economico_id'])
            ->filter(fn (object $row) => trim((string) $row->codigo) !== '')
            ->mapWithKeys(fn (object $row) => [(string) $row->codigo => (int) $row->destino_economico_id])
            ->all();
    }

    private function enrichPropertyRecordDestinations(array $caps): void
    {
        if (! ($caps['codigo_destino_economicos.destino_economico_id'] ?? false)) {
            $this->info('  → Skipping property destination enrichment (destino_economico_id column not present in source).');

            return;
        }

        $this->info('  → Enriching property_records.economic_destination_id from codigo_destino_economicos mapping...');

        $ecoDestIdMap = $this->economicDestinationIdsByCode();

        if (empty($ecoDestIdMap)) {
            $this->info('    ✓ No mappings found; skipping.');

            return;
        }

        if ($this->dryRun) {
            $pending = DB::table('property_records')
                ->whereNull('economic_destination_id')
                ->whereIn('economic_destination_code', array_keys($ecoDestIdMap))
                ->count();
            $this->info("    [DRY RUN] Would enrich {$pending} property records.");

            return;
        }

        $updated = 0;
        foreach ($ecoDestIdMap as $code => $destId) {
            // PHP turns the numeric key '0' into an int; compared as a number the database would
            // match every non-numeric code, so the code is always compared as the string it is.
            $updated += DB::table('property_records')
                ->whereNull('economic_destination_id')
                ->where('economic_destination_code', (string) $code)
                ->update(['economic_destination_id' => $destId]);
        }

        $this->recordStat('property_records_destination_enriched', $updated);
        $this->info("    ✓ {$updated} property records enriched with economic_destination_id.");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // DOCUMENTS
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateInvoices(): void
    {
        $this->info('  → Migrating factura_predials → property_tax_invoices + assessments...');
        $invoiceCount = 0;
        $assessmentCount = 0;
        $barcodeMismatches = [];
        $withoutAssessments = [];

        DB::connection($this->src)
            ->table('factura_predials')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($rows) use (&$invoiceCount, &$assessmentCount, &$barcodeMismatches, &$withoutAssessments) {
                foreach ($rows as $row) {
                    $data = json_decode($row->data, true) ?? [];

                    // A few invoices were written with a different offset than their era's; their own
                    // pague_hasta proves it (see legacyInvoiceOffsetHours()).
                    $offsetHours = LegacyTimestamps::invoiceOffsetHours($row->created_at, $data['pague_hasta'] ?? null);
                    $updatedOffsetHours = $row->updated_at === $row->created_at ? $offsetHours : null;
                    $liquidacion = $data['liquidacion'] ?? [];
                    $vigencias = $this->billedVigencias($liquidacion['vigencias'] ?? []);

                    // years: integer array of fiscal years covered by this invoice
                    $years = array_values(array_map(fn ($v) => (int) $v['vigencia'], $vigencias));

                    // barcode_string lives nested under barcode.human in v0.1
                    $barcodeString = $data['barcode']['human'] ?? $data['barcode_string'] ?? '';

                    // real invoice total is in liquidacion, not top-level "total" (which is owner count)
                    $amount = count($vigencias) === count($liquidacion['vigencias'] ?? [])
                        ? (float) ($liquidacion['total_liquidacion'] ?? $data['totales']['liquidacion'] ?? 0)
                        : (float) array_sum(array_column($vigencias, 'total_liquidacion'));

                    $billedAmount = $this->barcodeAmount($barcodeString);
                    if ($billedAmount !== null && abs($billedAmount - $amount) > 1) {
                        $barcodeMismatches[] = "#{$row->id} ({$amount} vs barcode {$billedAmount})";
                    }
                    // Absent, unparseable (v0.1 wrote e.g. April 31st) or more than 10 years in the past:
                    // fall back to the resolver.
                    $dueDate = LegacyTimestamps::deadlineDay($data['pague_hasta'] ?? null);
                    if ($dueDate !== null && Carbon::parse($dueDate)->lt($this->migrationDate->copy()->subYears(10))) {
                        $dueDate = null;
                    }

                    if (! $this->dryRun) {
                        $invoiceId = DB::table('property_tax_invoices')->where('consecutive', $row->id)->value('id') ?? $this->ulid();

                        $predioIdForInvoice = (int) ($liquidacion['predio_id'] ?? 0);
                        $propertyIdForInvoice = $predioIdForInvoice > 0 ? ($this->predioIdMap[(string) $predioIdForInvoice] ?? null) : null;

                        $firstYear = $years[0] ?? 0;
                        $statute = $this->statuteForYear($firstYear);

                        DB::table('property_tax_invoices')->updateOrInsert(
                            ['consecutive' => $row->id],
                            [
                                'id' => $invoiceId,
                                'property_id' => $propertyIdForInvoice,
                                'consecutive' => $row->id,
                                'amount' => $amount,
                                'years' => json_encode($years),
                                'barcode_string' => $barcodeString,
                                'barcode_bytes' => null,
                                'ip' => $row->ip ?? '',
                                'due_date' => $dueDate,
                                'paid_at' => ($data['factura_pagada'] ?? false) ? (LegacyTimestamps::event($row->updated_at, offsetHours: $updatedOffsetHours)) : null,
                                'deleted_at' => LegacyTimestamps::event($row->deleted_at, false),
                                'created_at' => LegacyTimestamps::event($row->created_at, offsetHours: $offsetHours),
                                'updated_at' => LegacyTimestamps::event($row->updated_at, offsetHours: $updatedOffsetHours),
                                'administrative_charge' => null, // set from the charge found in the vigencias, below
                            ],
                        );

                        $created = $this->createAssessmentsFromVigencias(
                            vigencias: $vigencias,
                            predioId: (int) ($liquidacion['predio_id'] ?? 0),
                            assessableType: 'invoice',
                            assessableId: $invoiceId,
                            createdAt: LegacyTimestamps::event($row->created_at, offsetHours: $offsetHours),
                        );
                        $assessmentCount += $created;
                        $this->syncDocumentAdministrativeCharge('property_tax_invoices', $invoiceId);

                        if ($created < count($years)) {
                            $withoutAssessments[] = $row->id;
                        }

                        if ($dueDate === null) {
                            // Load assessments as Eloquent models for the resolver
                            $eloquentAssessments = Assessment::query()
                                ->whereIn('id', DB::table('property_tax_assessments_documents')
                                    ->where('document_type', 'invoice')
                                    ->where('document_id', $invoiceId)
                                    ->select('assessment_id'))
                                ->with('incentive_discount')
                                ->get()
                                ->all();
                            if (! empty($eloquentAssessments) && $statute !== null) {
                                $dueDate = $this->dueDateResolver->resolve(
                                    $eloquentAssessments,
                                    Statute::find($statute->id),
                                    $this->migrationDate,
                                )->toDateString();
                            }
                        }

                        // Update due_date after resolver fallback
                        DB::table('property_tax_invoices')
                            ->where('id', $invoiceId)
                            ->update(['due_date' => $dueDate]);
                    }
                    $invoiceCount++;
                }
            });

        if ($barcodeMismatches !== []) {
            $this->addWarning('property_tax_invoices', 0, count($barcodeMismatches).' invoice(s) whose total differs from the amount in their barcode, e.g. '.implode(', ', array_slice($barcodeMismatches, 0, 5)));
        }

        $this->warnAboutDocumentsWithoutAssessments('property_tax_invoices', $withoutAssessments);

        $this->recordStat('property_tax_invoices', $invoiceCount);
        $this->recordStat('property_tax_invoices_assessments', $assessmentCount);
        $this->info("    ✓ {$invoiceCount} invoices, {$assessmentCount} assessments");
    }

    /**
     * v0.1 invoices list every vigencia of the property but flag the ones actually billed
     * with `selected`; when any vigencia is flagged, only those were billed. Documents
     * without flags bill everything.
     *
     * @param  array<int, array<string, mixed>>  $vigencias
     * @return array<int, array<string, mixed>>
     */
    private function billedVigencias(array $vigencias): array
    {
        $selected = array_values(array_filter($vigencias, fn (array $vigencia) => ($vigencia['selected'] ?? null) === true));

        return $selected === [] ? $vigencias : $selected;
    }

    /**
     * The amount (in pesos) printed in a v0.1 invoice barcode, application identifier (3900).
     */
    private function barcodeAmount(string $humanReadable): ?float
    {
        return preg_match('/\(3900\)(\d+)/', $humanReadable, $matches) === 1 ? (float) $matches[1] : null;
    }

    /**
     * Statute covering a fiscal year, memoized per year. `property_tax_statutes`
     * is small and fully migrated before invoices/assessments run, so the same
     * query (and result) would otherwise repeat across every row/year sharing
     * that year.
     */
    private function statuteForYear(int $year): ?object
    {
        if (array_key_exists($year, $this->statuteByYearCache)) {
            return $this->statuteByYearCache[$year] ?: null;
        }

        $statute = DB::table('property_tax_statutes')
            ->where('applies_from_year', '<=', $year)
            ->where(fn ($q) => $q->where('applies_to_year', '>=', $year)->orWhereNull('applies_to_year'))
            ->orderByDesc('applies_from_year')
            ->first();

        $this->statuteByYearCache[$year] = $statute ?? false;

        return $statute;
    }

    /**
     * property_tax_concept_rates id for a (type, year) pair. Only positive hits
     * are memoized: the implied-rate fallback below this can insert new
     * property_tax_concepts rows mid-run (one per distinct tasa_por_mil),
     * so a cached miss would wrongly hide a row inserted by a later call for
     * the same (type, year) with a different tasa — misses must always hit the DB.
     */
    private function conceptRateIdFor(string $type, int $year): ?int
    {
        $key = "{$type}:{$year}";

        if (array_key_exists($key, $this->conceptRateIdCache)) {
            return $this->conceptRateIdCache[$key] ?: null;
        }

        $rateIds = DB::table('property_tax_concepts as c')
            ->join('property_tax_concept_rates as cr', 'cr.concept_id', '=', 'c.id')
            ->where('c.type', $type)
            ->where('c.statute_id', $this->statuteForYear($year)?->id)
            ->where('cr.applies_from_year', '<=', $year)
            ->where(fn ($q) => $q->where('cr.applies_to_year', '>=', $year)->orWhereNull('cr.applies_to_year'))
            ->limit(2)
            ->pluck('cr.id');

        // Which rate a property detail used depends on the property (stratum, type, destination...), which
        // is not known here: link only when the year has a single candidate, else leave the link empty.
        $rateId = $rateIds->count() === 1 ? $rateIds->first() : false;
        $this->conceptRateIdCache[$key] = $rateId;

        return $rateId ?: null;
    }

    /**
     * property_records row for a (property, year) pair, memoized. Falls back to
     * the closest fiscal year on a miss, same as the original inline lookup.
     */
    private function propertyRecordForYear(string $propertyUlid, int $year): ?object
    {
        $key = "{$propertyUlid}:{$year}";

        if (array_key_exists($key, $this->propertyRecordCache)) {
            return $this->propertyRecordCache[$key] ?: null;
        }

        $record = DB::table('property_records')
            ->where('property_id', $propertyUlid)
            ->where('fiscal_year', $year)
            ->orderByDesc('created_at')->orderByDesc('updated_at')->orderByDesc('id')
            ->first();

        if (! $record) {
            $record = DB::table('property_records')
                ->where('property_id', $propertyUlid)
                ->orderByRaw('ABS(CAST(fiscal_year AS SIGNED) - ?)', [$year])
                ->orderByDesc('created_at')->orderByDesc('updated_at')->orderByDesc('id')
                ->first();
        }

        $this->propertyRecordCache[$key] = $record ?? false;

        return $record;
    }

    /**
     * Convert v0.1 liquidacion.vigencias into v0.2 property_tax_assessments + details.
     *
     * Each vigencia entry represents one fiscal year's calculation snapshot.
     * The predioId is the v0.1 integer FK; rate_id is resolved from the migrated
     * property_tax_concepts by type + year range.
     */
    private function createAssessmentsFromVigencias(
        array $vigencias,
        int $predioId,
        string $assessableType,
        string $assessableId,
        mixed $createdAt,
    ): int {
        $count = 0;
        $this->foldedAdministrativeCharge = 0.0;
        $propertyUlid = $this->predioIdMap[(string) $predioId] ?? null;

        if (! $propertyUlid) {
            // Predio was skipped (empty duplicate) — assessment silently skipped
            $this->logInfo("No property mapping for predio_id={$predioId}; skipping assessments.");

            return 0;
        }

        // Reuse the assessment a previous run created for the same document and fiscal year (the
        // link is the pivot table, not the stale assessable morph columns); anything left over is
        // removed once the document's current vigencias are written.
        $existing = DB::table('property_tax_assessments_documents as pivot')
            ->join('property_tax_assessments as assessment', 'assessment.id', '=', 'pivot.assessment_id')
            ->where('pivot.document_type', $assessableType)
            ->where('pivot.document_id', $assessableId)
            ->orderBy('pivot.id')
            ->get(['assessment.id', 'assessment.fiscal_year']);
        $reusableIds = $existing->unique('fiscal_year')->pluck('id', 'fiscal_year');
        $keptIds = [];

        $processedYears = [];

        foreach ($vigencias as $vigencia) {
            $year = (int) $vigencia['vigencia'];

            // Skip duplicate years within the same document (v0.1 data quality issue)
            if (isset($processedYears[$year])) {
                continue;
            }
            $processedYears[$year] = true;

            $record = $this->propertyRecordForYear($propertyUlid, $year);

            if (! $record) {
                $this->logInfo("No property_record for property={$propertyUlid} year={$year}; skipping.");

                continue;
            }

            $statute = $this->statuteForYear($year);

            if (! $statute) {
                $this->logInfo("No statute for year={$year}; skipping assessment for predio_id={$predioId}.");

                continue;
            }

            // v0.1's `predial` is already net of `predial_descuento` (and floored at the minimum),
            // while a v0.2 detail's `value` is the amount before the incentive discount.
            $foldedCharge = $this->foldedAdministrativeCharge($vigencia);
            $this->foldedAdministrativeCharge += $foldedCharge;

            $predial = (float) ($vigencia['predial'] ?? 0);
            $predialDiscount = (float) ($vigencia['predial_descuento'] ?? 0);
            $predialBeforeDiscount = $predial + $predialDiscount;

            if ($this->predialIsBeforeDiscount($vigencia, $foldedCharge)) {
                $predialBeforeDiscount = $predial;
                $predial -= $predialDiscount;
            }
            $bomberil = (float) ($vigencia['bomberil'] ?? 0);
            $ambiental = (float) ($vigencia['ambiental'] ?? 0);
            $alumbrado = (float) ($vigencia['alumbrado'] ?? 0);
            $diasMora = (float) ($vigencia['dias_mora'] ?? 0);

            $assessmentId = $reusableIds[$year] ?? $this->ulid();
            $keptIds[] = $assessmentId;

            DB::table('property_tax_assessments')->upsert([[
                'id' => $assessmentId,
                'fiscal_year' => $year,
                'total_value' => $predialBeforeDiscount + $bomberil + $ambiental + $alumbrado,
                // v0.2 keeps interest gross and the interest discount separate.
                'total_interest' => (float) ($vigencia['intereses_totales_sin_descuento']
                    ?? (($vigencia['total_intereses'] ?? 0) + ($vigencia['descuento_intereses'] ?? 0))) ?: null,
                'total_incentive_discount' => (float) ($vigencia['predial_descuento'] ?? 0) ?: null,
                'total_interest_discount' => (float) ($vigencia['descuento_intereses'] ?? 0) ?: null,
                // v0.1 folds the administrative charge (`recibo_caja`) into the vigencia total; v0.2
                // keeps it on the document, so leaving it here would charge it twice.
                'total' => (float) ($vigencia['total_liquidacion'] ?? 0) - $foldedCharge,
                'days_of_delay' => $diasMora > 0 ? $diasMora : null,
                'record_id' => $record->id,
                'statute_id' => $statute->id,
                'incentive_discount_id' => null,
                'interest_discount_id' => null,
                'created_at' => $createdAt,
                'updated_at' => now(),
            ]], ['id'], [
                'fiscal_year', 'total_value', 'total_interest', 'total_incentive_discount', 'total_interest_discount',
                'total', 'days_of_delay', 'record_id', 'statute_id', 'incentive_discount_id', 'interest_discount_id',
                'created_at', 'updated_at',
            ]);

            if (! isset($reusableIds[$year])) {
                DB::table('property_tax_assessments_documents')->insert([
                    'assessment_id' => $assessmentId,
                    'document_type' => $assessableType,
                    'document_id' => $assessableId,
                    'created_at' => $createdAt,
                    'updated_at' => now(),
                ]);
            }

            DB::table('property_tax_assessment_details')->where('assessment_id', $assessmentId)->delete();

            // Details per rate type — only for types with a non-zero amount
            $typeDetails = [
                'property' => ['value' => $predialBeforeDiscount, 'net' => $predial, 'interest' => (float) ($vigencia['predial_intereses'] ?? 0),   'incentive_discount' => (float) ($vigencia['predial_descuento'] ?? 0),   'interest_discount' => (float) ($vigencia['predial_descuento_intereses'] ?? 0)],
                'fire_department' => ['value' => $bomberil, 'net' => $bomberil,  'interest' => (float) ($vigencia['bomberil_intereses'] ?? 0),  'incentive_discount' => 0.0, 'interest_discount' => (float) ($vigencia['bomberil_descuento_intereses'] ?? 0)],
                'environmental' => ['value' => $ambiental, 'net' => $ambiental, 'interest' => (float) ($vigencia['ambiental_intereses'] ?? 0), 'incentive_discount' => 0.0, 'interest_discount' => (float) ($vigencia['ambiental_descuento_intereses'] ?? 0)],
                'street_lighting' => ['value' => $alumbrado, 'net' => $alumbrado, 'interest' => 0.0, 'incentive_discount' => 0.0, 'interest_discount' => 0.0],
            ];

            foreach ($typeDetails as $type => $amounts) {
                if ($amounts['value'] <= 0 && $amounts['interest'] <= 0) {
                    continue;
                }

                $conceptRateId = $this->conceptRateIdFor($type, $year);

                if (! $conceptRateId) {
                    // No configured concept covers this type/year (expected for years without full
                    // estratificacion coverage, or a surcharge that was never configured). The
                    // detail's value/interest are already fully resolved absolute amounts from v0.1,
                    // so record it with no concept_rate_id link rather than dropping the amount or
                    // fabricating a placeholder concept that would leak into live calculations.
                    $this->logInfo("No concept for type={$type} year={$year}; recording detail without a concept_rate_id link.");
                }

                $detailTotal = max(0.0, $amounts['net'] + $amounts['interest'] - $amounts['interest_discount']);

                DB::table('property_tax_assessment_details')->insert([
                    'id' => $this->ulid(),
                    'type' => $type,
                    'value' => $amounts['value'],
                    'net_value' => $amounts['net'],
                    'interest' => $amounts['interest'] ?: null,
                    'incentive_discount' => $amounts['incentive_discount'] ?: null,
                    'interest_discount' => $amounts['interest_discount'] ?: null,
                    'total' => $detailTotal,
                    'concept_rate_id' => $conceptRateId,
                    'assessment_id' => $assessmentId,
                    'created_at' => $createdAt,
                    'updated_at' => now(),
                ]);
            }

            $count++;
        }

        $staleIds = $existing->pluck('id')->diff($keptIds);
        if ($staleIds->isNotEmpty()) {
            // The pivot and detail rows go with the assessment (cascade).
            DB::table('property_tax_assessments')->whereIn('id', $staleIds)->delete();
        }

        return $count;
    }

    /**
     * A document's administrative charge is what v0.1 billed inside its vigencias (see
     * foldedAdministrativeCharge()), not the statute's current charge: v0.2 adds the document's charge to
     * its assessments, so the two together reproduce the amount v0.1 billed.
     */
    private function syncDocumentAdministrativeCharge(string $table, string $documentId): void
    {
        DB::table($table)->where('id', $documentId)->update([
            'administrative_charge' => $this->foldedAdministrativeCharge > 0 ? $this->foldedAdministrativeCharge : null,
        ]);
    }

    /**
     * @param  array<int, int|string>  $documentIds
     */
    private function warnAboutDocumentsWithoutAssessments(string $table, array $documentIds): void
    {
        if ($documentIds !== []) {
            $this->addWarning($table, 0, count($documentIds).' document(s) with billed years that got no assessment (the property has no record for that year, or no statute covers it); amount and years were kept, e.g. #'.implode(', #', array_slice($documentIds, 0, 5)));
        }
    }

    /**
     * Almost always v0.1's `predial` is already net of `predial_descuento`. A few older vigencias stored
     * it before the discount instead; their total only adds up when the discount is subtracted from it.
     * Both readings are tried and the one that reproduces the vigencia's total wins (net by default).
     *
     * @param  array<string, mixed>  $vigencia
     */
    private function predialIsBeforeDiscount(array $vigencia, float $foldedCharge): bool
    {
        $discount = (float) ($vigencia['predial_descuento'] ?? 0);

        if ($discount <= 0) {
            return false;
        }

        $others = (float) ($vigencia['bomberil'] ?? 0) + (float) ($vigencia['ambiental'] ?? 0)
            + (float) ($vigencia['alumbrado'] ?? 0) + (float) ($vigencia['total_intereses'] ?? 0) + $foldedCharge;
        $total = (float) ($vigencia['total_liquidacion'] ?? 0);
        $predial = (float) ($vigencia['predial'] ?? 0);

        return abs($total - ($predial + $others)) > 1 && abs($total - ($predial - $discount + $others)) <= 1;
    }

    /**
     * v0.1 folds the administrative charge (`recibo_caja`) into every vigencia total, whether or not the
     * vigencia carries a `cobro_recibo_caja` key. The amount is only trusted when it is the demonstrable
     * difference between the vigencia total and its own components (net predial, surcharges, net
     * interest), so a charge is never taken out of a total that did not contain it.
     *
     * @param  array<string, mixed>  $vigencia
     */
    private function foldedAdministrativeCharge(array $vigencia): float
    {
        $declared = (float) ($vigencia['cobro_recibo_caja'] ?? 0);
        $statuteCharge = (float) ($vigencia['estatuto']['recibo_caja'] ?? 0);
        $components = (float) ($vigencia['predial'] ?? 0) + (float) ($vigencia['bomberil'] ?? 0)
            + (float) ($vigencia['ambiental'] ?? 0) + (float) ($vigencia['alumbrado'] ?? 0)
            + (float) ($vigencia['total_intereses'] ?? 0);
        $residual = (float) ($vigencia['total_liquidacion'] ?? 0) - $components;

        foreach (array_filter([$declared, $statuteCharge]) as $candidate) {
            if (abs($residual - $candidate) <= 1) {
                return $candidate;
            }
        }

        return $declared;
    }

    /**
     * Staff-issued persuasive notices. v0.1 saved the whole property snapshot; what was billed is the
     * `selected` vigencias (their sum is `totales.liquidacion`). v0.1 recorded no due date, barcode,
     * payment or administrative charge for them, so those stay empty, and they belong to no mass
     * generation, so they stay staff-only.
     */
    private function migratePersuasiveInvoices(): void
    {
        if (! $this->sourceHasTable('facturas_persuasivas')) {
            return;
        }

        $this->info('  → Migrating facturas_persuasivas → property_tax_persuasive_invoices...');
        $count = 0;
        $noProperty = [];
        $unnumbered = [];
        $incomplete = [];
        $nextConsecutive = (int) DB::connection($this->src)->table('facturas_persuasivas')->max('consecutivo');
        $persuasiveType = 'persuasive_invoice';

        DB::connection($this->src)->table('facturas_persuasivas')->orderBy('id')->chunk($this->batchSize, function ($rows) use (&$count, &$noProperty, &$unnumbered, &$incomplete, &$nextConsecutive, $persuasiveType) {
            foreach ($rows as $row) {
                $data = json_decode($row->data ?? '', true) ?? [];
                $predioId = (int) ($data['liquidacion']['predio_id'] ?? $data['id'] ?? 0);
                $vigencias = collect($this->billedVigencias($data['liquidacion']['vigencias'] ?? []))
                    ->unique(fn (array $vigencia) => (int) $vigencia['vigencia'])
                    ->values()
                    ->all();
                $years = collect($vigencias)->map(fn (array $vigencia) => (int) $vigencia['vigencia'])->sort()->values()->all();
                $propertyId = $this->predioIdMap[(string) $predioId] ?? null;

                if ($propertyId === null) {
                    $noProperty[] = $row->id;
                }

                if ($row->consecutivo === null) {
                    $row->consecutivo = ++$nextConsecutive;
                    $unnumbered[] = $row->id;
                }

                $createdAt = LegacyTimestamps::event($row->created_at);
                $notice = [
                    'id' => $this->stableId('property_tax_persuasive_invoices', ['consecutive' => $row->consecutivo]),
                    'property_id' => $propertyId,
                    'persuasive_invoice_generation_id' => null,
                    'consecutive' => $row->consecutivo,
                    'amount' => array_sum(array_column($vigencias, 'total_liquidacion')),
                    'years' => json_encode($years),
                    'due_date' => null,
                    'ip' => $row->ip ?? '',
                    'paid_at' => null,
                    'deleted_at' => LegacyTimestamps::event($row->deleted_at, false),
                    'created_at' => $createdAt,
                    'updated_at' => LegacyTimestamps::event($row->updated_at),
                ];

                if (! $this->dryRun) {
                    DB::table('property_tax_persuasive_invoices')->upsert([$notice], ['id'], array_keys(Arr::except($notice, 'id')));

                    $assessments = $this->createAssessmentsFromVigencias(
                        vigencias: $vigencias,
                        predioId: $predioId,
                        assessableType: $persuasiveType,
                        assessableId: $notice['id'],
                        createdAt: $createdAt,
                    );

                    if ($assessments !== count($years)) {
                        $incomplete[] = $row->id;
                    }
                }
                $count++;
            }
        });

        foreach ([
            [$noProperty, 'persuasive notice(s) whose property was not migrated; saved without a property and without assessments'],
            [$unnumbered, 'persuasive notice(s) had no consecutive in v0.1 and were numbered after the last one'],
            [$incomplete, 'persuasive notice(s) with billed years that could not get an assessment (no property record or statute for that year)'],
        ] as [$ids, $message]) {
            if ($ids !== []) {
                $this->addWarning('facturas_persuasivas', 0, count($ids)." {$message}, e.g. ids ".implode(', ', array_slice($ids, 0, 5)));
            }
        }

        $this->recordStat('property_tax_persuasive_invoices', $count);
        $this->info("    ✓ {$count} persuasive notices");
    }

    /**
     * Gateway history is imported for reference only: the invoice's paid status stays exactly as
     * v0.1 recorded it, and rows go in through the query builder so no payment event fires (no
     * Financiero voucher is queued for a payment that was settled long ago).
     *
     * A v0.1 `pending` transaction never completed, so it is imported as `expired`; an open status
     * would block annulling and re-paying the invoice.
     */
    private function migratePaymentTransactions(): void
    {
        if (! $this->sourceHasTable('predial_transactions')) {
            return;
        }

        $this->info('  → Migrating predial_transactions → electronic_payments...');
        $count = 0;
        $skipped = 0;
        $invoiceType = 'invoice';

        DB::connection($this->src)
            ->table('predial_transactions')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($transactions) use (&$count, &$skipped, $invoiceType) {
                $rows = [];

                foreach ($transactions as $transaction) {
                    $invoiceId = DB::table('property_tax_invoices')->where('consecutive', $transaction->factura_predial_id)->value('id');

                    if ($invoiceId === null) {
                        $this->addWarning('predial_transactions', $transaction->id, "No migrated invoice #{$transaction->factura_predial_id}; skipping payment.");
                        $skipped++;

                        continue;
                    }

                    $ticketData = json_decode($transaction->data_transaction ?? '', true) ?? [];
                    $webhookData = json_decode($transaction->data_webhook ?? '', true) ?? [];
                    $createdAt = LegacyTimestamps::event($transaction->created_at);
                    $updatedAt = LegacyTimestamps::event($transaction->updated_at);
                    $status = match ($transaction->status) {
                        'success' => 'succeeded',
                        'failed' => 'declined',
                        default => 'expired',
                    };

                    $rows[] = [
                        'id' => $this->stableId('electronic_payments', [
                            'payable_type' => $invoiceType,
                            'payable_id' => $invoiceId,
                            'created_at' => $createdAt,
                            'amount' => $transaction->amount,
                        ]),
                        'status' => $status,
                        'provider' => $transaction->payment_provider,
                        'amount' => $transaction->amount,
                        'currency' => 'COP',
                        'service_transaction_id' => $ticketData['TicketId'] ?? $webhookData['TicketId'] ?? null,
                        'payable_type' => $invoiceType,
                        'payable_id' => $invoiceId,
                        'service_data' => json_encode([[
                            'action' => 'dfu_import',
                            'timestamp' => $this->migrationDate->toISOString(),
                            'data' => [
                                'v0_1_uuid' => $transaction->uuid,
                                'v0_1_status' => $transaction->status,
                                'transaction' => $ticketData,
                                'webhook' => $webhookData,
                            ],
                        ]]),
                        'processed_at' => in_array($status, ['succeeded', 'declined'], true) ? $updatedAt : null,
                        'created_at' => $createdAt,
                        'updated_at' => $updatedAt,
                    ];
                    $count++;
                }

                if (! $this->dryRun && $rows !== []) {
                    DB::table('electronic_payments')->upsert($rows, ['id'], array_keys(Arr::except($rows[0], 'id')));
                }
            });

        $this->recordStat('electronic_payments', $count);
        $this->recordStat('electronic_payments_skipped', $skipped);
        $this->info("    ✓ {$count} payments ({$skipped} skipped)");
    }

    private function migrateAccountStatements(): void
    {
        $this->info('  → Migrating estado_cuentas → property_tax_account_statements...');
        $count = 0;
        $assessmentCount = 0;
        $withoutAssessments = [];

        DB::connection($this->src)
            ->table('estado_cuentas')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($rows) use (&$count, &$assessmentCount, &$withoutAssessments) {
                foreach ($rows as $row) {
                    $stmtData = json_decode($row->data, true) ?? [];
                    $stmtLiquidacion = $stmtData['liquidacion'] ?? [];
                    // Like invoices, a statement lists the years v0.1 flagged as selected (all when none is).
                    $stmtVigencias = $this->billedVigencias($stmtLiquidacion['vigencias'] ?? []);
                    $years = array_values(array_map(fn ($v) => (int) $v['vigencia'], $stmtVigencias));

                    $stmtPredioId = (int) ($stmtData['id'] ?? 0);
                    $stmtPropertyId = $stmtPredioId > 0 ? ($this->predioIdMap[(string) $stmtPredioId] ?? null) : null;

                    if (! $this->dryRun) {
                        $stmtId = DB::table('property_tax_account_statements')->where('consecutive', $row->id)->value('id') ?? $this->ulid();

                        DB::table('property_tax_account_statements')->updateOrInsert(
                            ['consecutive' => $row->id],
                            [
                                'id' => $stmtId,
                                'property_id' => $stmtPropertyId,
                                'consecutive' => $row->id,
                                'years' => json_encode($years),
                                // v0.1 statements had no validity, and a date derived from the interest start was
                                // already past for most of them.
                                'valid_before' => null,
                                'ip' => $row->ip,
                                'administrative_charge' => null, // set from the charge found in the vigencias, below
                                'deleted_at' => null, // no deleted_at in v0.1 estado_cuentas
                                'created_at' => LegacyTimestamps::event($row->created_at),
                                'updated_at' => LegacyTimestamps::event($row->updated_at),
                            ]
                        );

                        $created = $this->createAssessmentsFromVigencias(
                            vigencias: $stmtVigencias,
                            predioId: $stmtPredioId,
                            assessableType: 'account_statement',
                            assessableId: $stmtId,
                            createdAt: LegacyTimestamps::event($row->created_at),
                        );
                        $assessmentCount += $created;
                        $this->syncDocumentAdministrativeCharge('property_tax_account_statements', $stmtId);

                        if ($created < count($years)) {
                            $withoutAssessments[] = $row->id;
                        }
                    }
                    $count++;
                }
            });

        $this->warnAboutDocumentsWithoutAssessments('property_tax_account_statements', $withoutAssessments);

        $this->recordStat('property_tax_account_statements', $count);
        $this->recordStat('property_tax_account_statements_assessments', $assessmentCount);
        $this->info("    ✓ {$count} account statements, {$assessmentCount} assessments");
    }

    private function migrateClearanceCertificates(): void
    {
        if (! $this->sourceHasTable('paz_y_salvos')) {
            return;
        }

        $this->info('  → Migrating paz_y_salvos → property_tax_clearance_certificates...');
        $count = 0;
        $longPurposes = [];

        DB::connection($this->src)
            ->table('paz_y_salvos')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($rows) use (&$count, &$longPurposes) {
                $inserts = [];
                foreach ($rows as $row) {
                    $data = json_decode($row->data ?? '{}', true) ?? [];
                    $predioId = $data['id'] ?? null;

                    $count++;

                    // The certificate keeps the number v0.1 printed on it (its primary key).
                    $inserts[] = [
                        'id' => $this->stableId('property_tax_clearance_certificates', ['consecutive' => $row->id]),
                        'property_id' => $predioId !== null ? ($this->predioIdMap[(string) $predioId] ?? null) : null,
                        'consecutive' => $row->id,
                        'valid_until' => LegacyTimestamps::validUntil($data['hasta'] ?? null),
                        'purpose' => $this->clearancePurpose($data['concepto'] ?? null, $row->id, $longPurposes),
                        'cash_receipt_number' => ((int) ($data['tesorecibocaja_id'] ?? 0)) > 0 ? (string) (int) $data['tesorecibocaja_id'] : null,
                        'ip' => $row->ip ?? null,
                        'deleted_at' => LegacyTimestamps::event($row->deleted_at, false),
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                    ];
                }

                if (! $this->dryRun && $inserts) {
                    DB::table('property_tax_clearance_certificates')->upsert($inserts, ['id'], array_keys(Arr::except($inserts[0], 'id')));
                }
            });

        if ($longPurposes !== []) {
            $this->addWarning('paz_y_salvos', 0, count($longPurposes).' clearance certificate(s) had a purpose longer than 255 characters, which was cut to fit: #'.implode(', #', array_slice($longPurposes, 0, 10)));
        }

        $this->recordStat('property_tax_clearance_certificates', $count);
        $this->info("    ✓ {$count} clearance certificates");
    }

    /**
     * The purpose column holds 255 characters. Cutting it here (instead of letting the database do it)
     * makes the loss visible in the log.
     *
     * @param  array<int, int|string>  $longPurposes
     */
    private function clearancePurpose(?string $purpose, int|string $certificateId, array &$longPurposes): ?string
    {
        if ($purpose !== null && mb_strlen($purpose) > 255) {
            $longPurposes[] = $certificateId;

            return mb_substr($purpose, 0, 255);
        }

        return $purpose;
    }

    private function migrateForgiveness(): void
    {
        $this->info('  → Migrating prescripcions → property_tax_forgiveness...');
        $count = 0;

        $rows = DB::connection($this->src)->table('prescripcions')->get();
        $inserts = [];
        foreach ($rows as $row) {
            $data = json_decode($row->data ?? '{}', true) ?? [];
            $predioId = $data['id'] ?? null;

            $years = array_values(array_map(
                fn ($v) => (int) $v['vigencia'],
                array_filter($data['liquidacion']['vigencias'] ?? [], fn ($v) => $v['selected'] ?? $v['isSelected'] ?? false),
            ));

            $count++;

            // The resolution keeps the number v0.1 gave it (its primary key).
            $inserts[] = [
                'id' => $this->stableId('property_tax_forgiveness', ['consecutive' => $row->id]),
                'property_id' => $predioId !== null ? ($this->predioIdMap[(string) $predioId] ?? null) : null,
                'years' => $years !== [] ? json_encode($years) : null,
                'amount' => $data['totales']['liquidacion'] ?? null,
                'resolution_number' => $row->resolucion,
                'consecutive' => $row->id,
                'ip' => $row->ip ?? null,
                'created_by' => isset($row->user_id) ? ($this->userIdMap[(string) $row->user_id] ?? null) : null,
                'deleted_at' => LegacyTimestamps::event($row->deleted_at, false),
                'created_at' => LegacyTimestamps::event($row->created_at),
                'updated_at' => LegacyTimestamps::event($row->updated_at),
            ];

            $this->logInfo('Migrated forgiveness has no proof document (v0.1 never captured one)', ['v0_1_id' => $row->id]);
        }

        $settledRecords = 0;

        if (! $this->dryRun && $inserts) {
            DB::table('property_tax_forgiveness')->upsert($inserts, ['id'], array_keys(Arr::except($inserts[0], 'id')));

            // v0.1 marked a prescribed year as paid (pagado); v0.2 links it to the forgiveness that settled it.
            foreach ($inserts as $forgiveness) {
                if ($forgiveness['deleted_at'] === null && $forgiveness['property_id'] !== null && $forgiveness['years'] !== null) {
                    $settledRecords += $this->settleMigratedRecords(
                        Forgiveness::class,
                        $forgiveness['id'],
                        $forgiveness['property_id'],
                        json_decode($forgiveness['years'], true),
                        $forgiveness['created_at'],
                    );
                }
            }
        }

        $this->recordStat('property_tax_forgiveness', $count);
        $this->recordStat('property_tax_forgiveness_settled_records', $settledRecords);
        $this->recordStat('property_tax_forgiveness_missing_document', $count);
        $this->info("    ✓ {$count} forgiveness records ({$count} missing a proof document — migrated from v0.1)");
    }

    /**
     * Exoneraciones and exentos only ever lived in the legacy Financiero
     * database (v0.1 never imported them; it collapsed their years into
     * `pagado`), so they are read through the tenant's legacy credentials.
     * Only active (estado 'S') headers and details are taken. No voucher is
     * posted: the legacy screens already booked types 32 and 33.
     */
    private function migrateLegacyExemptions(): void
    {
        $this->info('  → Migrating Financiero tesoexoneracion / tesoexentos → property_tax_exemptions...');

        if (blank(tenant()?->legacy_database_credentials)) {
            // Copying them is opt-in (--copy-legacy-credentials), so their absence is the normal case, not a warning.
            $this->info('    - Skipped: the tenant has no legacy Financiero credentials (run with --copy-legacy-credentials).');
            $this->recordStat('property_tax_exemptions', 0);

            return;
        }

        $legacy = tenant()->legacyDatabase();
        $count = 0;
        $settledRecords = 0;
        $unmatched = 0;

        $sources = [
            [ExemptionKind::EXONERATION, 'tesoexoneracion', 'tesoexoneracion_det'],
            [ExemptionKind::EXEMPTION, 'tesoexentos', 'tesoexentos_det'],
        ];

        try {
            foreach ($sources as [$kind, $headerTable, $detailTable]) {
                if (! $legacy->getSchemaBuilder()->hasTable($headerTable)) {
                    continue;
                }

                foreach ($legacy->table($headerTable)->where('estado', 'S')->orderBy('id')->get() as $row) {
                    // v0.1 keyed properties on the first 30 characters of Financiero's cédula catastral.
                    $propertyId = DB::table('properties')
                        ->where('cadastral_code', substr(trim((string) $row->cedulacatastral), 0, 30))
                        ->value('id');

                    if ($propertyId === null) {
                        $unmatched++;
                        $this->addWarning($headerTable, $row->id, "No property matches cédula catastral {$row->cedulacatastral}");

                        continue;
                    }

                    // tesoexentos_det points to its header; tesoexoneracion_det only shares the cédula and date.
                    $years = $legacy->table($detailTable)
                        ->where('estado', 'S')
                        ->when(
                            $kind === ExemptionKind::EXEMPTION,
                            fn ($query) => $query->where('id_cab', $row->id),
                            fn ($query) => $query->where('cedulacatastral', $row->cedulacatastral)->where('fecha', $row->fecha),
                        )
                        ->pluck('vigencia')
                        ->map(fn ($year): int => (int) $year)
                        ->unique()
                        ->values()
                        ->all();

                    $count++;
                    $createdAt = LegacyTimestamps::event($row->fecha);
                    $exemption = [
                        'id' => $this->stableId('property_tax_exemptions', ['kind' => $kind->value, 'consecutive' => $row->id]),
                        'kind' => $kind->value,
                        'property_id' => $propertyId,
                        'consecutive' => $row->id,
                        'amount' => null,
                        'resolution_number' => filled($row->resolucion) ? $row->resolucion : null,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ];

                    if ($this->dryRun) {
                        continue;
                    }

                    DB::table('property_tax_exemptions')->upsert([$exemption], ['id'], array_keys(Arr::except($exemption, 'id')));
                    $settledRecords += $this->settleMigratedRecords(Exemption::class, $exemption['id'], $propertyId, $years, $createdAt);
                }
            }
        } finally {
            tenant()->legacyDatabaseClose();
        }

        $this->recordStat('property_tax_exemptions', $count);
        $this->recordStat('property_tax_exemptions_settled_records', $settledRecords);
        $this->recordStat('property_tax_exemptions_unmatched_property', $unmatched);
        $this->info("    ✓ {$count} exemptions ({$settledRecords} records settled, {$unmatched} without a matching property)");
    }

    /**
     * Points the records of the given years at the document that settled
     * them. v0.1 and the legacy screens recorded those years as paid, so the
     * imported paid_at is cleared: the years were settled, not paid.
     *
     * @param  array<int>  $years
     */
    private function settleMigratedRecords(string $settlerClass, string $settlerId, string $propertyId, array $years, mixed $settledAt): int
    {
        return DB::table('property_records')
            ->where('property_id', $propertyId)
            ->whereIn('fiscal_year', $years)
            ->update([
                'paid_at' => null,
                'settled_by_type' => (new $settlerClass)->getMorphClass(),
                'settled_by_id' => $settlerId,
                'settled_at' => $settledAt,
            ]);
    }

    // ═══════════════════════════════════════════════════════════════════════
    // IMPORT RESULTS
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateImportResults(): void
    {
        $this->info('  → Migrating predial_igac_updates → property_data_import_results...');
        $count = 0;
        $detailCount = 0;

        $rows = DB::connection($this->src)->table('predial_igac_updates')->get();
        foreach ($rows as $row) {
            $status = $this->resolveImportStatus($row);

            if (! $this->dryRun) {
                DB::table('property_data_import_results')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'type' => $row->type,
                        'status' => $status,
                        'filename' => $row->filename,
                        'file' => $row->file,
                        'exception' => $row->exception ?? null,
                        'ip' => null, // no IP in v0.1 predial_igac_updates
                        'finished_at' => LegacyTimestamps::event($row->finished_at, false),
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                    ]
                );
            }
            $count++;
        }

        // Migrate details into the structured 0.2 audit table while preserving the full legacy row.
        DB::connection($this->src)
            ->table('predial_igac_update_details')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($details) use (&$detailCount) {
                $inserts = [];
                foreach ($details as $detail) {
                    $importResultId = $detail->predial_igac_update_id
                        ?? $detail->import_result_id
                        ?? $detail->update_id
                        ?? null;

                    if ($importResultId === null) {
                        $this->addWarning('predial_igac_update_details', $detail->id, 'No import result id found; skipping detail.');

                        continue;
                    }

                    $inserts[] = [
                        'id' => $detail->id,
                        'import_result_id' => $importResultId,
                        'line' => $detail->line ?? $detail->linea ?? null,
                        'exception' => $detail->exception ?? $detail->error ?? null,
                        'date' => $detail->vigencia ?? $detail->date ?? $detail->fecha ?? null,
                        'cadastral_code' => $detail->cadastral_code ?? $detail->codigo_catastro ?? null,
                        'property_type' => $detail->property_type ?? $detail->tipo_predio ?? null,
                        'owner_order' => $detail->orden ?? $detail->owner_order ?? $detail->orden_propietario ?? null,
                        'owner_total' => $detail->total ?? $detail->owner_total ?? $detail->total_propietarios ?? null,
                        'stratum' => $detail->stratum ?? $detail->estrato ?? null,
                        'owner_name' => $detail->owner_name ?? $detail->nombre_propietario ?? null,
                        'document_type' => $detail->document_type ?? $detail->tipo_documento ?? null,
                        'document' => $detail->document ?? $detail->documento ?? null,
                        'address' => $detail->address ?? $detail->direccion ?? null,
                        'economic_destination' => $detail->codigo_destino_economico ?? $detail->economic_destination ?? $detail->destino_economico ?? null,
                        'hectares' => $detail->hectares ?? $detail->hectareas ?? null,
                        'square_meters' => $detail->square_meters ?? $detail->metros_cuadrados ?? null,
                        'constructed_area' => $detail->constructed_area ?? $detail->area_construida ?? null,
                        'appraisal_value' => $detail->appraisal_value ?? $detail->avaluo ?? $detail->valor_avaluo ?? null,
                        'created_at' => LegacyTimestamps::event($detail->created_at),
                        'updated_at' => LegacyTimestamps::event($detail->updated_at),
                    ];
                    $detailCount++;
                }
                if (! $this->dryRun && count($inserts)) {
                    DB::table('property_data_import_result_details')->upsert($inserts, ['id'], array_keys(Arr::except($inserts[0], 'id')));
                }
            });

        $this->recordStat('property_data_import_results', $count);
        $this->recordStat('property_data_import_result_details', $detailCount);
        $this->info("    ✓ {$count} import results, {$detailCount} details");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // PAYROLL
    // ═══════════════════════════════════════════════════════════════════════

    private function migratePayrollSheets(): void
    {
        if (! $this->sourceHasTable('raw_planillas')) {
            return;
        }

        $this->info('  → Migrating raw_planillas/hum_operadores_planillas_det → payroll_sheets/payroll_sheet_entries...');
        $count = 0;
        $detailCount = 0;

        $rows = DB::connection($this->src)->table('raw_planillas')->get();
        foreach ($rows as $row) {
            if (! $this->dryRun) {
                DB::table('payroll_sheets')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'filename' => $row->filename,
                        'path' => $row->path,
                        'fiscal_year' => $row->vigencia,
                        'month' => $row->mes,
                        'operator' => $row->operador,
                        'approved' => $row->aprobada ?? false,
                        'office_user_id' => isset($row->user_id) ? ($this->userIdMap[(string) $row->user_id] ?? null) : null,
                        'created_at' => LegacyTimestamps::event($row->created_at),
                        'updated_at' => LegacyTimestamps::event($row->updated_at),
                        'deleted_at' => LegacyTimestamps::event($row->deleted_at, false),
                    ]
                );
            }
            $count++;
        }

        DB::connection($this->src)
            ->table('hum_operadores_planillas_det')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($details) use (&$detailCount) {
                $inserts = [];
                foreach ($details as $detail) {
                    $inserts[] = [
                        'id' => $detail->id,
                        'payroll_sheet_id' => $detail->raw_planilla_id,
                        'identification_number' => $detail->documento,
                        'identification_type' => 'cc',
                        'start_day' => $detail->dia_inicio,
                        'end_day' => $detail->dia_fin,
                        'days' => $detail->dias,
                        'is_vacation' => $detail->vacaciones,
                        'is_sick_leave' => $detail->incapacidad,
                        'ibc' => $detail->ibc,
                        'arl' => $detail->arl,
                        'ibc_arl' => $detail->ibc_arl,
                        'employee_pension' => $detail->pension_empleado,
                        'employer_pension' => $detail->pension_empresa,
                        'total_pension' => $detail->pension_total,
                        'solidarity_fund' => $detail->fondo_solidaridad,
                        'employee_health' => $detail->salud_empleado,
                        'employer_health' => $detail->salud_empresa,
                        'total_health' => $detail->salud_total,
                        'payroll_tax_ibc' => $detail->ibc_parafiscales,
                        'cajacf' => $detail->cajacf,
                        'sena' => $detail->sena,
                        'icbf' => $detail->icbf,
                        'technical_institutes' => $detail->instecnicos,
                        'esap' => $detail->esap,
                    ];
                    $detailCount++;
                }
                if (! $this->dryRun && count($inserts)) {
                    DB::table('payroll_sheet_entries')->insertOrIgnore($inserts);
                }
            });

        $this->logInfo("Migrated {$count} payroll sheets; original .xlsx files were not copied (DFU has no filesystem access to the source app)");
        $this->recordStat('payroll_sheets', $count);
        $this->recordStat('payroll_sheet_entries', $detailCount);
        $this->info("    ✓ {$count} payroll sheets, {$detailCount} entries");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // INTEGRITY CHECKS
    // ═══════════════════════════════════════════════════════════════════════

    private function runIntegrityChecks(): void
    {
        $this->info('');
        $this->info('Running post-migration integrity checks...');

        // Check 1: All property_records have valid property_id
        $orphaned = DB::table('property_records as pr')
            ->leftJoin('properties as p', 'pr.property_id', '=', 'p.id')
            ->whereNull('p.id')
            ->count();
        if ($orphaned > 0) {
            $this->addWarning('integrity', 'property_records', "{$orphaned} records with invalid property_id");
        } else {
            $this->info('  ✓ All property_records have valid property_id');
        }

        // Check 2: property_records with a non-null property_type_id that has no match
        $missingTypes = DB::table('property_records as pr')
            ->leftJoin('property_types as pt', 'pr.property_type_id', '=', 'pt.id')
            ->whereNotNull('pr.property_type_id')
            ->whereNull('pt.id')
            ->count();
        if ($missingTypes > 0) {
            $this->addWarning('integrity', 'property_records', "{$missingTypes} records with invalid property_type_id");
        } else {
            $this->info('  ✓ All property_records have valid property_type_id');
        }

        // Check 3: All normalized economic destination ids are valid when present.
        $missingCodes = DB::table('property_records as pr')
            ->leftJoin('property_tax_economic_destinations as ed', 'pr.economic_destination_id', '=', 'ed.id')
            ->whereNotNull('pr.economic_destination_id')
            ->whereNull('ed.id')
            ->count();
        if ($missingCodes > 0) {
            $this->addWarning('integrity', 'property_records', "{$missingCodes} records with invalid economic_destination_id");
        } else {
            $this->info('  ✓ All property_records have valid economic_destination_id values');
        }

        // Check 4: All property_tax_concepts have valid statute_id
        $missingStatutes = DB::table('property_tax_concepts as c')
            ->leftJoin('property_tax_statutes as s', 'c.statute_id', '=', 's.id')
            ->whereNull('s.id')
            ->count();
        if ($missingStatutes > 0) {
            $this->addWarning('integrity', 'property_tax_concepts', "{$missingStatutes} concepts with invalid statute_id");
        } else {
            $this->info('  ✓ All concepts have valid statute_id');
        }

        // Check 5: properties count (exclude empty bulk-import shells that have no data)
        $srcCount = DB::connection($this->src)->table('predios as p')
            ->where(function ($q) {
                $q->whereExists(fn ($s) => $s->from('predio_informacions')->whereColumn('predio_id', 'p.id'))
                    ->orWhereExists(fn ($s) => $s->from('predio_avaluos')->whereColumn('predio_id', 'p.id'));
            })
            ->count();
        $tgtCount = DB::table('properties')->count();
        $this->info("  ℹ Source predios: {$srcCount} | Target properties: {$tgtCount}");
        if (abs($srcCount - $tgtCount) > ($srcCount * 0.05)) {
            $this->addWarning('integrity', 'properties', "Count mismatch exceeds 5%: src={$srcCount} tgt={$tgtCount}");
        }

        // Check 7: an assessment's detail lines add up to its total (v0.1 sometimes stored totals that do not
        // follow from its own components; those are kept as billed and listed here).
        $unbalanced = DB::table('property_tax_assessments as assessment')
            ->joinSub(
                DB::table('property_tax_assessment_details')->selectRaw('assessment_id, SUM(total) AS details_total')->groupBy('assessment_id'),
                'detail',
                'detail.assessment_id',
                '=',
                'assessment.id'
            )
            ->whereRaw('ABS(assessment.total - detail.details_total) > 1')
            ->pluck('assessment.id');
        if ($unbalanced->isNotEmpty()) {
            $this->addWarning('integrity', 'assessment_details', $unbalanced->count().' assessment(s) whose detail lines do not add up to their total (inconsistent v0.1 figures, kept as billed), e.g. '.$unbalanced->take(5)->implode(', '));
        }

        // Check 6: interest_rates count
        $srcIR = DB::connection($this->src)->table('interes')->count();
        $tgtIR = DB::table('interest_rates')->count();
        if ($srcIR !== $tgtIR) {
            $this->addWarning('integrity', 'interest_rates', "Count mismatch: src={$srcIR} tgt={$tgtIR}");
        } else {
            $this->info("  ✓ interest_rates count matches ({$tgtIR})");
        }
    }

    // ═══════════════════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════════════════

    private function runSection(string $label, callable $fn): void
    {
        $this->info('');
        $this->info("── {$label} ──────────────────────────");
        $this->currentSection = $label;
        try {
            if (! $this->dryRun) {
                DB::transaction($fn);
            } else {
                $fn();
            }
            $this->info('  ✓ Section complete.');
        } catch (Throwable $e) {
            $this->sectionFailed = true;
            $this->error("  ✗ Section failed: {$e->getMessage()}");
            $this->addWarning($label, 'section', $e->getMessage());
            Log::error("DFU section '{$label}' failed", ['exception' => $e]);
        } finally {
            $this->flushLog();
            $this->currentSection = null;
        }
    }

    /**
     * Creates (or, on a re-run, updates in place) the Concept for a statute and type
     * together with its single ConceptRate from a flat array (identity fields
     * alongside value/period fields). Returns the Concept id — callers attaching
     * caps (Concept-scoped) can use it directly; callers attaching filters must
     * look up the ConceptRate id via `concept_id`.
     */
    private function insertConcept(array $data): ?int
    {
        if ($this->dryRun) {
            return null;
        }

        $rateFields = ['value', 'divisor', 'applies_from_year', 'applies_to_year', 'applies_from_month', 'applies_to_month'];
        $rateData = array_intersect_key($data, array_flip($rateFields));
        $conceptData = array_diff_key($data, array_flip($rateFields));

        $conceptId = DB::table('property_tax_concepts')
            ->where('statute_id', $data['statute_id'])
            ->where('type', $data['type'])
            ->value('id');

        if ($conceptId === null) {
            $conceptId = DB::table('property_tax_concepts')->insertGetId($conceptData);
        } else {
            DB::table('property_tax_concepts')->where('id', $conceptId)->update(Arr::except($conceptData, ['created_at']));
        }

        $rateId = DB::table('property_tax_concept_rates')->where('concept_id', $conceptId)->orderBy('id')->value('id');
        $rateRow = $rateData + [
            'concept_id' => $conceptId,
            'created_at' => $conceptData['created_at'] ?? now(),
            'updated_at' => $conceptData['updated_at'] ?? now(),
        ];

        if ($rateId === null) {
            DB::table('property_tax_concept_rates')->insert($rateRow);
        } else {
            DB::table('property_tax_concept_rates')->where('id', $rateId)->update(Arr::except($rateRow, ['created_at']));
        }

        return $conceptId;
    }

    private function attachLegacyNormCap(?int $conceptId, bool $enabled, float $percentage, mixed $createdAt, mixed $updatedAt): void
    {
        if ($this->dryRun || ! $enabled || $conceptId === null) {
            return;
        }

        $this->applyCapToConcept($conceptId, 'prev_amount_percentage_increase', $percentage, $createdAt, $updatedAt);
    }

    /**
     * Gives the concept a cap of this type, or updates the percentage of the one it
     * already has (a re-run), so each concept owns its caps and editing one never
     * touches another statute's.
     */
    private function applyCapToConcept(int $conceptId, string $type, float $percentage, mixed $createdAt, mixed $updatedAt, array $extraValues = []): void
    {
        $values = json_encode([$percentage, ...$extraValues]);

        $capId = DB::table('property_tax_concept_applied_caps as applied')
            ->join('property_tax_concept_caps as cap', 'cap.id', '=', 'applied.concept_cap_id')
            ->where('applied.concept_id', $conceptId)
            ->where('cap.type', $type)
            ->value('cap.id');

        if ($capId !== null) {
            DB::table('property_tax_concept_caps')->where('id', $capId)->update(['values' => $values, 'priority' => self::CAP_PRIORITIES[$type] ?? 100, 'updated_at' => $updatedAt]);

            return;
        }

        $capId = DB::table('property_tax_concept_caps')->insertGetId([
            'type' => $type,
            'values' => $values,
            'priority' => self::CAP_PRIORITIES[$type] ?? 100,
            'deleted_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);

        DB::table('property_tax_concept_applied_caps')->insert([
            'concept_cap_id' => $capId,
            'concept_id' => $conceptId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function attachLawCaps(int $statuteId, float $percentage, mixed $createdAt, mixed $updatedAt): void
    {
        if ($this->dryRun) {
            return;
        }

        $conceptIds = DB::table('property_tax_concepts')
            ->where('statute_id', $statuteId)
            ->where('type', 'property')
            ->pluck('id');

        foreach ($conceptIds as $conceptId) {
            $this->applyCapToConcept($conceptId, 'law44_of_1990', $percentage, $createdAt, $updatedAt, [ConceptCapCallables::DEFAULT_EXEMPT_DESTINATIONS]);
            $this->applyCapToConcept($conceptId, 'law1995_of_2019', $percentage, $createdAt, $updatedAt, [ConceptCapCallables::DEFAULT_EXEMPT_DESTINATIONS]);
        }
    }

    private function attachAllStatuteLawCaps(): void
    {
        if ($this->dryRun) {
            return;
        }

        $this->info('  → Attaching law caps to all property rate settings...');
        $statutes = DB::table('property_tax_statutes')->get();

        // norma_predial_tasa carries the allowed year-over-year increase percentage (e.g. 100
        // for "can't more than double"). law44of1990()/law1995of2019() treat an empty `values`
        // as "cap not configured" and no-op, so the percentage must be migrated — the pivot
        // existing alone isn't enough. Statutes with norma_predial disabled get no cap at all,
        // matching how the bomberil/ambiental norma caps are gated on their own flags.
        $sourceEstatutosById = DB::connection($this->src)->table('estatutos')->get()->keyBy('id');

        foreach ($statutes as $statute) {
            $sourceEstatuto = $sourceEstatutosById->get($statute->id);

            if ($sourceEstatuto === null || ! $sourceEstatuto->norma_predial) {
                continue;
            }

            $this->attachLawCaps(
                statuteId: $statute->id,
                percentage: (float) $sourceEstatuto->norma_predial_tasa,
                createdAt: $statute->created_at ?? now(),
                updatedAt: $statute->updated_at ?? now(),
            );
        }
    }

    private function attachFilterToRate(int $filterId, int $conceptRateId): void
    {
        $attached = DB::table('property_tax_concept_rate_applied_filters')
            ->where('concept_rate_filter_id', $filterId)
            ->where('concept_rate_id', $conceptRateId)
            ->exists();

        if (! $attached) {
            DB::table('property_tax_concept_rate_applied_filters')->insert([
                'concept_rate_filter_id' => $filterId,
                'concept_rate_id' => $conceptRateId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function findOrCreateFilter(string $type, array $values, mixed $createdAt, mixed $updatedAt): int
    {
        $valuesJson = json_encode(array_values($values));

        $existing = DB::table('property_tax_concept_rate_filters')
            ->where('type', $type)
            ->where('values', $valuesJson)
            ->value('id');

        if ($existing !== null) {
            return $existing;
        }

        return DB::table('property_tax_concept_rate_filters')->insertGetId([
            'type' => $type,
            'values' => $valuesJson,
            'deleted_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);
    }

    private function resolveFilterType(string $tarifaType): ?string
    {
        // Normalize the polymorphic type
        $type = class_basename($tarifaType);

        return match ($type) {
            'PredioEstrato' => 'stratum_matches',
            'RangoAvaluo' => 'appraisal_in_fiscal_unit_range',
            default => null,
        };
    }

    private function resolveFilterValue(string $filterType, object $estratificacion): mixed
    {
        return match ($filterType) {
            'stratum_matches' => DB::connection($this->src)
                ->table('predio_estratos')
                ->where('id', $estratificacion->tarifa_id)
                ->value('estrato'),
            'appraisal_in_fiscal_unit_range' => $estratificacion->tarifa_id,
            default => null,
        };
    }

    private function mapTipoDocumento(?string $tipo): string
    {
        // Covers both v0.1 full codes and single-letter IGAC codes (IdType::maps()['igac'])
        $map = [
            'CC' => 'cc',
            'C' => 'cc',   // IGAC: Cédula de Ciudadanía
            'NI' => 'nit',
            'NIT' => 'nit',
            'N' => 'nit',  // IGAC: NIT
            '9' => 'nit',  // Malformed NIT edge case
            'CE' => 'ce',
            'E' => 'ce',   // IGAC: Cédula de Extranjería
            'TI' => 'ti',
            'T' => 'ti',   // IGAC: Tarjeta de Identidad
            'RC' => 'rc',
            'R' => 'rc',   // IGAC: Registro Civil
            'PA' => 'pp',  // v0.1 alias for Pasaporte
            'PP' => 'pp',
            'P' => 'pp',   // IGAC: Pasaporte
            'PEP' => 'pep',
            'DIE' => 'die',
            'TE' => 'te',
            'NUIP' => 'nuip',
            'U' => 'nuip', // IGAC: NUIP
            'X' => 'x',   // IGAC blank/unknown placeholder
            '' => 'x',    // Empty string — treat as blank
        ];
        $tipoNormalized = strtoupper(trim($tipo ?? ''));
        if (isset($map[$tipoNormalized])) {
            return $map[$tipoNormalized];
        }
        // Unknown type — use blank placeholder; 'x' signals an invalid/unresolvable document
        $this->unknownDocumentTypes["'{$tipo}'"] = ($this->unknownDocumentTypes["'{$tipo}'"] ?? 0) + 1;

        return 'x';
    }

    private function resolveImportStatus(object $row): string
    {
        if (isset($row->failed_at) && $row->failed_at) {
            return 'failed';
        }
        if (isset($row->processing) && $row->processing && ! $row->finished_at) {
            return 'pending';
        }
        if ($row->finished_at) {
            return 'completed';
        }

        return 'pending';
    }

    /**
     * The v0.1 source is only ever read. A UTC session keeps its timestamps comparable, and utf8mb4 keeps
     * four-byte characters intact.
     *
     * @return array<string, mixed>
     */
    private function sourceConnectionConfig(string $database): array
    {
        $driver = $this->option('source-driver') ?? 'mysql';

        if ($driver === 'sqlite') {
            return ['driver' => 'sqlite', 'database' => $database, 'prefix' => ''];
        }

        return [
            'driver' => $driver,
            'host' => $this->option('source-host'),
            'port' => (int) $this->option('source-port'),
            'database' => $database,
            'username' => $this->option('source-user'),
            'password' => $this->sourcePassword(),
            'charset' => 'utf8mb4',
            'timezone' => '+00:00',
            'prefix' => '',
        ];
    }

    /**
     * `--source-password` shows up in the process list and shell history, so the password can also come
     * from the DFU_SOURCE_PASSWORD environment variable.
     */
    private function sourcePassword(): string
    {
        return (string) ($this->option('source-password') ?? env('DFU_SOURCE_PASSWORD', ''));
    }

    private function sourceHasTable(string $table): bool
    {
        return DB::connection($this->src)->getSchemaBuilder()->hasTable($table);
    }

    private function addWarning(string $entity, mixed $id, string $message): void
    {
        $this->warnings[] = compact('entity', 'id', 'message');
        if ($this->getOutput()->isVerbose()) {
            $this->warn("    ⚠ [{$entity}#{$id}] {$message}");
        }
        if (! $this->dryRun) {
            // Written once the section's transaction is over, so a rolled-back section does not erase them.
            $this->logBuffer[] = [
                'section' => $this->currentSection ?? $entity,
                'entity' => $entity,
                'v0_1_id' => (string) $id,
                'v0_2_id' => null,
                'status' => 'warning',
                'message' => $message,
                'run_id' => $this->runId,
                'created_at' => now(),
            ];
        }
    }

    /**
     * Write the buffered warnings to the tenant's migration log. A log failure must never fail the
     * migration itself, so it is reported and the run continues.
     */
    private function flushLog(): void
    {
        if ($this->logBuffer === []) {
            return;
        }

        try {
            DB::table('dfu_migration_log')->insert($this->logBuffer);
        } catch (Throwable $e) {
            $rows = count($this->logBuffer);
            Log::error('DFU could not write its migration log', ['exception' => $e, 'rows' => $rows]);
            $this->error("  ✗ Could not write {$rows} warning(s) to dfu_migration_log: {$e->getMessage()}");
        }

        $this->logBuffer = [];
    }

    private function logInfo(string $message, array $context = []): void
    {
        if ($this->getOutput()->isVerbose()) {
            $this->info("    [info] {$message}: ".json_encode($context));
        }
        Log::info("DFU: {$message}", $context);
    }

    private function recordStat(string $key, int $count): void
    {
        $this->stats[$key] = ($this->stats[$key] ?? 0) + $count;
    }

    private function printSummary(): void
    {
        $this->flushLog();

        $this->info('');
        $this->info('═══════════════════════════════════════════════════════');
        $this->info('MIGRATION SUMMARY');
        $this->info('═══════════════════════════════════════════════════════');

        foreach ($this->stats as $key => $count) {
            $this->info(sprintf('  %-50s %d', $key, $count));
        }

        $this->info('');
        $warnCount = count($this->warnings);
        if ($warnCount > 0) {
            $this->warn("⚠  {$warnCount} warning(s) emitted:");
            foreach (collect($this->warnings)->countBy('entity') as $entity => $count) {
                $this->warn(sprintf('     %-40s %d', $entity, $count));
            }
            $this->warn("   Details: SELECT section, entity, v0_1_id, message FROM dfu_migration_log WHERE run_id = '{$this->runId}';");
        } else {
            $this->info('✓  No warnings. Migration completed cleanly.');
        }

        if ($this->dryRun) {
            $this->warn('[DRY RUN] No data was written. Remove --dry-run to execute.');
        }
    }
}
