<?php

/**
 * AMS Data Fixer Upper (DFU) - Laravel Migration
 *
 * PRIMARY IMPLEMENTATION
 *
 * Migrates production tenant data from v0.1 schema to v0.2 schema.
 *
 * USAGE:
 *   php artisan migrate:dfu
 *     --source-db=<v0.1 database name>
 *     --source-host=<host>
 *     --source-port=<port>
 *     --source-user=<user>
 *     --source-password=<password>
 *     --dry-run          (validate only, no writes)
 *     --verbose          (extra logging)
 *     --batch-size=500   (records per batch, default 500)
 *
 * REQUIREMENTS:
 *   - Laravel 13+
 *   - Target DB configured as default DB connection (v0.2 schema already applied)
 *   - Source DB accessible from the same host
 *
 * SAFETY:
 *   - All writes are inside transactions per entity type
 *   - Source DB is never written to
 *   - Idempotent: re-running skips already-migrated records
 *   - Full logging to dfu_migration_log table
 */

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDueDateResolver;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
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
        {--skip-users : Skip user migration}
        {--skip-properties : Skip property migration}
        {--skip-settings : Skip settings migration}
        {--skip-documents : Skip document migration}
        {--tenant= : Tenant ID — initializes tenancy before running so all writes go to that tenant\'s v0.2 database}
    ';

    protected $description = 'Migrate v0.1 tenant database to v0.2 schema (DFU)';

    /** @var string Source DB connection name */
    private string $src = 'dfu_source';

    private bool $dryRun = false;

    private int $batchSize = 500;

    /** @var array<string,string> v0.1 bigint predio_id → v0.2 ULID property_id */
    private array $predioIdMap = [];

    /** @var array<string,string> v0.1 bigint user_id → v0.2 ULID private_user_id */
    private array $userIdMap = [];

    /** @var array Track migration stats */
    private array $stats = [];

    /** @var array Warnings/errors accumulated */
    private array $warnings = [];

    /** @var array<string, array<int,int>> Cache: impliedRateMap[$tasa][$year] => rate_setting id */
    private array $impliedRateMap = [];

    private CarbonInterface $migrationDate;

    private PropertyTaxDueDateResolver $dueDateResolver;

    protected function ulid(): string
    {
        return strtolower((string) Str::ulid());
    }

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');
        $this->batchSize = (int) $this->option('batch-size');
        $this->migrationDate = Carbon::now();
        $this->dueDateResolver = app(PropertyTaxDueDateResolver::class);

        $this->info('=== AMS Data Fixer Upper (DFU) — Laravel Migration ===');
        if ($this->dryRun) {
            $this->warn('[DRY RUN] No data will be written.');
        }

        if ($this->option('central-db')) {
            return $this->migrateCentral();
        }

        // ── 0. Optional: initialize tenancy so writes go to tenant's v0.2 DB ─
        if ($tenantId = $this->option('tenant')) {
            $tenant = Tenant::query()->where('id', $tenantId)->first();
            if (! $tenant) {
                $this->error("✗ Tenant '{$tenantId}' not found.");

                return self::FAILURE;
            }
            tenancy()->initialize($tenant);
            $this->info("✓ Tenancy initialized for tenant: {$tenant->id} → DB: {$tenant->tenancy_db_name}");
        }

        // ── 1. Configure source connection ────────────────────────────────
        $this->configureSourceConnection();

        // ── 2. Ensure migration log table exists (skipped in dry-run) ────────
        if (! $this->dryRun) {
            $this->ensureMigrationLogTable();
        }

        // ── 3. Detect source capabilities and run all sections ────────────
        $this->runAllSections();

        // ── 4. Summary ────────────────────────────────────────────────────
        $this->printSummary();

        return count($this->warnings) > 0 ? self::FAILURE : self::SUCCESS;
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
        config(['database.connections.'.$centralConnection => [
            'driver' => $this->option('source-driver') ?? 'mysql',
            'host' => $this->option('source-host'),
            'port' => (int) $this->option('source-port'),
            'database' => $centralDb,
            'username' => $this->option('source-user'),
            'password' => $this->option('source-password') ?? '',
            'charset' => 'utf8',
            'prefix' => '',
        ]]);

        try {
            DB::connection($centralConnection)->getPdo();
            $this->info("✓ Connected to central DB: {$centralDb}");
        } catch (Throwable $e) {
            $this->error("✗ Cannot connect to central DB: {$e->getMessage()}");

            return self::FAILURE;
        }

        $v1Tenants = DB::connection($centralConnection)->table('tenants')->get();
        $domains = DB::connection($centralConnection)->table('domains')->get()->groupBy('tenant_id');

        $this->info("Found {$v1Tenants->count()} tenants in central DB.");

        $overallFailures = 0;

        foreach ($v1Tenants as $v1Tenant) {
            $this->info('');
            $this->info('══════════════════════════════════════════════════════');
            $this->info("TENANT: {$v1Tenant->id}");

            $data = json_decode($v1Tenant->data ?? '{}', true) ?? [];

            // ── Resolve source DB for this tenant ────────────────────────
            if ($prefix !== null) {
                $sourceDb = $prefix.$v1Tenant->id;
            } else {
                $sourceDb = $data['financiero_db']['database'] ?? null;
                if (! $sourceDb) {
                    $this->error("  ✗ No financiero_db.database for tenant {$v1Tenant->id}; skipping.");
                    $overallFailures++;

                    continue;
                }
            }

            // ── Resolve source credentials ────────────────────────────────
            // In prefix mode (local dev) reuse --source-* credentials.
            // Otherwise use embedded financiero_db credentials.
            if ($prefix !== null) {
                $srcUser = $this->option('source-user');
                $srcPassword = $this->option('source-password') ?? '';
            } else {
                $srcUser = $data['financiero_db']['username'] ?? $this->option('source-user');
                $srcPassword = $data['financiero_db']['password'] ?? $this->option('source-password') ?? '';
            }

            // ── Wire v0.2 source connection ───────────────────────────────
            config(['database.connections.'.$this->src => [
                'driver' => $this->option('source-driver') ?? 'mysql',
                'host' => $this->option('source-host'),
                'port' => (int) $this->option('source-port'),
                'database' => $sourceDb,
                'username' => $srcUser,
                'password' => $srcPassword,
                'charset' => 'utf8',
                'prefix' => '',
            ]]);
            DB::purge($this->src);

            try {
                DB::connection($this->src)->getPdo();
                $this->info("  ✓ Connected to source DB: {$sourceDb}");
            } catch (Throwable $e) {
                $this->error("  ✗ Cannot connect to source DB {$sourceDb}: {$e->getMessage()}; skipping.");
                $overallFailures++;

                continue;
            }

            // ── Create or find the v0.2 Tenant ───────────────────────────
            tenancy()->end();

            $v2Tenant = $this->findOrCreateV2Tenant($v1Tenant->id, $data, $v1Tenant->created_at);

            if (! $v2Tenant) {
                $overallFailures++;

                continue;
            }

            // ── Create domains ────────────────────────────────────────────
            if (! $this->dryRun) {
                foreach ($domains[$v1Tenant->id] ?? [] as $domain) {
                    $v2Tenant->domains()->firstOrCreate(['domain' => $domain->domain]);
                }
            }

            // ── Initialize tenancy → writes go to this tenant's v0.2 DB ──
            tenancy()->initialize($v2Tenant);
            $this->info("  ✓ Tenancy initialized → DB: {$v2Tenant->tenancy_db_name}");

            // ── Reset per-tenant state ────────────────────────────────────
            $this->predioIdMap = [];
            $this->userIdMap = [];
            $this->stats = [];
            $this->warnings = [];
            $this->impliedRateMap = [];

            // ── Ensure migration log ──────────────────────────────────────
            if (! $this->dryRun) {
                $this->ensureMigrationLogTable();
            }

            // ── Run all data migration sections ───────────────────────────
            $this->runAllSections();
            $this->printSummary();

            if (count($this->warnings) > 0) {
                $overallFailures++;
            }
        }

        $this->info('');
        $this->info('═══════════════════════════════════════════════════════');
        $this->info("CENTRAL MIGRATION COMPLETE — {$v1Tenants->count()} tenants processed, {$overallFailures} with warnings.");
        $this->info('═══════════════════════════════════════════════════════');

        return $overallFailures > 0 ? self::FAILURE : self::SUCCESS;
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

        $attrs = [
            'name' => $data['nombre'] ?? 'Sin nombre',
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

        // Store v0.1 credentials in legacy_database_credentials for future legacyDatabase() use
        $legacyCreds = $data['financiero_db'] ?? [];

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
            $this->info("  ✓ Created v0.2 tenant: {$tenant->id} ({$tenant->name})");

            return $tenant;
        } catch (Throwable $e) {
            $this->error("  ✗ Failed to create v0.2 tenant: {$e->getMessage()}");

            return null;
        }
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
            'Properties' => fn () => $this->migrateProperties($caps),
            'Property Destination Enrichment' => fn () => $this->enrichPropertyRecordDestinations($caps),
            'Documents' => fn () => $this->migrateDocuments(),
            'Import Results' => fn () => $this->migrateImportResults(),
        ];

        foreach ($sections as $label => $fn) {
            $this->runSection($label, $fn);
        }

        $this->runIntegrityChecks();
    }

    // ═══════════════════════════════════════════════════════════════════════
    // SETUP
    // ═══════════════════════════════════════════════════════════════════════

    private function configureSourceConnection(): void
    {
        $driver = $this->option('source-driver') ?? 'mysql';

        if (! $this->option('source-db')) {
            $this->error('--source-db is required.');
            exit(self::FAILURE);
        }

        if ($driver !== 'sqlite' && ! $this->option('source-user')) {
            $this->error('--source-user is required.');
            exit(self::FAILURE);
        }

        if ($driver === 'sqlite') {
            $config = [
                'driver' => 'sqlite',
                'database' => $this->option('source-db'),
                'prefix' => '',
            ];
        } else {
            $config = [
                'driver' => $driver,
                'host' => $this->option('source-host'),
                'port' => (int) $this->option('source-port'),
                'database' => $this->option('source-db'),
                'username' => $this->option('source-user'),
                'password' => $this->option('source-password') ?? '',
                'charset' => 'utf8',
                'prefix' => '',
            ];
        }

        config(['database.connections.'.$this->src => $config]);

        try {
            DB::connection($this->src)->getPdo();
            $this->info("✓ Connected to source DB: {$this->option('source-db')}");
        } catch (Throwable $e) {
            $this->error("✗ Cannot connect to source DB: {$e->getMessage()}");
            exit(self::FAILURE);
        }
    }

    private function ensureMigrationLogTable(): void
    {
        if (Schema::hasTable('dfu_migration_log')) {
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
                        'deleted_at' => $row->deleted_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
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
                        'deleted_at' => $row->deleted_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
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
                        'deleted_at' => $row->deleted_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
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
                        'deleted_at' => $row->deleted_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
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
                        'deleted_at' => $row->deleted_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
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
                        'deleted_at' => $row->deleted_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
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
                    // es_nacional=1: incentive discount — 'hasta' is a month deadline
                    DB::table('property_tax_incentive_discounts')->updateOrInsert(
                        ['id' => $row->id],
                        [
                            'value' => $row->porcentaje,
                            'applies_from_month' => null,
                            'applies_to_month' => $row->hasta,
                            'applies_from_year' => null,
                            'applies_to_year' => null,
                            'deleted_at' => $row->deleted_at ?? null,
                            'created_at' => $row->created_at ?? now(),
                            'updated_at' => $row->updated_at ?? now(),
                        ]
                    );
                    $incentiveCount++;
                } else {
                    // es_nacional=0: interest discount — 'hasta' is a year deadline
                    DB::table('property_tax_interest_discounts')->updateOrInsert(
                        ['id' => $row->id],
                        [
                            'value' => $row->porcentaje,
                            'applies_from_year' => null,
                            'applies_to_year' => $row->hasta,
                            'deleted_at' => $row->deleted_at ?? null,
                            'created_at' => $row->created_at ?? now(),
                            'updated_at' => $row->updated_at ?? now(),
                        ]
                    );
                    $interestCount++;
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
        $this->migrateRateSettingsFromStatutes();
        $this->migrateStratificacionRates();
        $this->migrateIgacDerivedRateSettings();
        $this->attachAllStatuteLawCaps();
    }

    private function migrateStatutes(): void
    {
        $this->info('  → Migrating statutes...');
        $rows = DB::connection($this->src)->table('estatutos')->get();
        $count = 0;

        foreach ($rows as $row) {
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
                        'interest_start_month' => $row->inicio_anio ?? 1,
                        'interest_start_year' => null,
                        'round_to_thousands' => property_exists($row, 'redondeo_miles') ? (bool) $row->redondeo_miles : false,
                        'deleted_at' => $row->deleted_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
                    ]
                );
            }
            $count++;
        }

        $this->recordStat('property_tax_statutes', $count);
        $this->info("    ✓ {$count} statutes");
    }

    private function migrateRateSettingsFromStatutes(): void
    {
        $this->info('  → Migrating rate settings from estatutos...');
        $caps = $this->detectSourceCapabilities();
        $estatutos = DB::connection($this->src)->table('estatutos')->whereNull('deleted_at')->get();
        $rateCount = 0;
        $interestDiscountCount = 0;

        // Preload all predio_tipo IDs for alumbrado filter generation
        $allPredioTipoIds = DB::connection($this->src)->table('predio_tipos')->whereNull('deleted_at')->pluck('id');
        $ruralPredioTipoIds = DB::connection($this->src)->table('predio_tipos')->whereNull('deleted_at')->where('codigo', '00')->pluck('id');
        $urbanPredioTipoIds = DB::connection($this->src)->table('predio_tipos')->whereNull('deleted_at')->where('codigo', '!=', '00')->pluck('id');

        foreach ($estatutos as $estatuto) {
            $createdAt = $estatuto->created_at ?? now();
            $updatedAt = $estatuto->updated_at ?? now();

            // ─── Fire department rate ─────────────────────────────────────
            if ($estatuto->bomberil) {
                $hasInterest = isset($estatuto->intereses_bomberil) ? (bool) $estatuto->intereses_bomberil : true;
                $hasInterestDiscount = isset($estatuto->desc_intereses_bomberil) && $estatuto->desc_intereses_bomberil > 0;

                $fireDepartmentRateId = $this->insertRateSetting([
                    'type' => 'fire_department',
                    'value' => $estatuto->bomberil_tasa,
                    'min_value' => $estatuto->min_bomberil ?? null,
                    'divisor' => ($estatuto->bomberil_tarifa ?? false) ? 100 : 1000,
                    'applies_from_year' => $estatuto->vigencia_desde,
                    'applies_to_year' => $estatuto->vigencia_hasta,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => false,
                    'has_interest' => $hasInterest,
                    'has_interest_discount' => $hasInterestDiscount,
                    'statute_id' => $estatuto->id,
                    'parent_rate_id' => null,
                    'parent_rate_type' => ($estatuto->bomberil_predial ?? false) ? 'property' : null,
                    'deleted_at' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                ]);
                $rateCount++;

                // Create interest discount record for bomberil if applicable
                if ($hasInterestDiscount && ! $this->dryRun) {
                    DB::table('property_tax_interest_discounts')->insertOrIgnore([[
                        'value' => $estatuto->desc_intereses_bomberil,
                        'applies_from_year' => $estatuto->vigencia_desde,
                        'applies_to_year' => $estatuto->vigencia_hasta,
                        'deleted_at' => null,
                        'created_at' => $createdAt,
                        'updated_at' => $updatedAt,
                    ]]);
                    $interestDiscountCount++;
                }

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

                $environmentalRateId = $this->insertRateSetting([
                    'type' => 'environmental',
                    'value' => $estatuto->ambiental_tasa,
                    'min_value' => null,
                    'divisor' => ($estatuto->ambiental_tarifa ?? false) ? 100 : 1000,
                    'applies_from_year' => $estatuto->vigencia_desde,
                    'applies_to_year' => $estatuto->vigencia_hasta,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => false,
                    'has_interest' => true,
                    'has_interest_discount' => $hasInterestDiscount,
                    'statute_id' => $estatuto->id,
                    'parent_rate_id' => null,
                    'parent_rate_type' => ($estatuto->ambiental_predial ?? false) ? 'property' : null,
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
                $streetLightingRateId = $this->insertRateSetting([
                    'type' => 'street_lighting',
                    'value' => $estatuto->alumbrado_tasa,
                    'min_value' => null,
                    'divisor' => ($estatuto->alumbrado_tarifa ?? false) ? 100 : 1000,
                    'applies_from_year' => $estatuto->vigencia_desde,
                    'applies_to_year' => $estatuto->vigencia_hasta,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => false,
                    'has_interest' => false,
                    'has_interest_discount' => false,
                    'statute_id' => $estatuto->id,
                    'parent_rate_id' => null,
                    'deleted_at' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                ]);
                $rateCount++;

                // Add property_type filter for alumbrado_urbano/alumbrado_rural flags
                if ($streetLightingRateId !== null && ! $this->dryRun) {
                    $hasUrbanCol = isset($estatuto->alumbrado_urbano);
                    $hasRuralCol = isset($estatuto->alumbrado_rural);

                    if ($hasUrbanCol && $hasRuralCol) {
                        $applicable = collect();
                        if ($estatuto->alumbrado_rural) {
                            $applicable = $applicable->merge($ruralPredioTipoIds);
                        }
                        if ($estatuto->alumbrado_urbano) {
                            $applicable = $applicable->merge($urbanPredioTipoIds);
                        }

                        // Only add filter when NOT all types are covered (partial coverage)
                        if ($applicable->isNotEmpty() && $applicable->count() < $allPredioTipoIds->count()) {
                            $alumbradoFilterId = $this->findOrCreateFilter(
                                'property_type_matches',
                                $applicable->unique()->values()->all(),
                                $createdAt,
                                $updatedAt
                            );
                            DB::table('property_tax_rate_modifiers')->insertOrIgnore([
                                'modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter',
                                'modifier_id' => $alumbradoFilterId,
                                'rate_id' => $streetLightingRateId,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                }
            }
        }

        $this->recordStat('property_tax_rate_settings_from_estatutos', $rateCount);
        $this->recordStat('property_tax_interest_discounts', $interestDiscountCount);
        $this->info("    ✓ {$rateCount} rate settings, {$interestDiscountCount} interest discounts");
    }

    private function migrateStratificacionRates(): void
    {
        $this->info('  → Migrating estratificaciones as consolidated rate settings + filters...');

        /**
         * v0.1 estratificaciones: each row = (vigencia, predio_tipo, destino_eco, tarifa_type, tarifa_id, tasa)
         * tarifa_type determines filter type:
         *   PredioEstrato  → stratum_matches filter (grouped by tasa — each distinct tasa = one rate_setting)
         *   RangoAvaluo    → appraisal_in_fiscal_unit_range filter (grouped by tarifa_id)
         *
         * Consolidation: group by (predio_tipo, destino, tarifa fingerprint, statute_id) across vigencias.
         * All vigencias sharing the same rate+statute collapse into one rate_setting spanning min→max vigencia.
         */
        $estratificaciones = DB::connection($this->src)
            ->table('estratificacions')
            ->whereNull('deleted_at')
            ->orderBy('vigencia')
            ->orderBy('predio_tipo_id')
            ->orderBy('destino_economico_id')
            ->get();

        // Build statute lookup: vigencia year → statute id
        $statuteByYear = [];
        $statutes = DB::table('property_tax_statutes')->get();
        foreach ($statutes as $statute) {
            for ($y = (int) $statute->applies_from_year; $y <= (int) ($statute->applies_to_year ?? 9999); $y++) {
                $statuteByYear[$y] = $statute;
            }
        }

        $rateCount = 0;
        $filterCount = 0;
        $skipCount = 0;

        // Step 1: group each row into its (predio_tipo, destino, fingerprint, statute) bucket
        $consolidationBuckets = [];
        foreach ($estratificaciones as $e) {
            $filterType = $this->resolveFilterType($e->tarifa_type);
            if (! $filterType) {
                $skipCount++;

                continue;
            }

            $statute = $statuteByYear[(int) $e->vigencia] ?? null;
            if (! $statute) {
                $skipCount++;

                continue;
            }

            // Fingerprint distinguishes by tarifa_id for RangoAvaluo and by tasa for PredioEstrato
            $fingerprint = $filterType === 'appraisal_in_fiscal_unit_range'
                ? "range_{$e->tarifa_id}"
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
                    'created_at' => $e->created_at ?? now(),
                    'updated_at' => $e->updated_at ?? now(),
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

            // Idempotency: find an existing rate setting that already has these exact three filters attached.
            $filterIdsSorted = collect([$filterId, $propTypeFilterId, $ecoFilterId])->sort()->values()->all();
            $rateId = null;

            $candidateIds = DB::table('property_tax_rate_settings')
                ->where('type', 'property')
                ->where('value', $bucket['tasa'])
                ->where('applies_from_year', $minVigencia)
                ->where('applies_to_year', $maxVigencia)
                ->where('statute_id', $bucket['statute']->id)
                ->pluck('id');

            foreach ($candidateIds as $candidateId) {
                $existingFilterIds = DB::table('property_tax_rate_modifiers')
                    ->where('rate_id', $candidateId)
                    ->where('modifier_type', 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter')
                    ->pluck('modifier_id')
                    ->sort()
                    ->values()
                    ->all();

                if ($existingFilterIds === $filterIdsSorted) {
                    $rateId = $candidateId;
                    break;
                }
            }

            if ($rateId === null) {
                $rateId = DB::table('property_tax_rate_settings')->insertGetId([
                    'type' => 'property',
                    'value' => $bucket['tasa'],
                    'min_value' => null,
                    'divisor' => 1000,
                    'applies_from_year' => $minVigencia,
                    'applies_to_year' => $maxVigencia,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => true,
                    'has_interest' => true,
                    'has_interest_discount' => true,
                    'statute_id' => $bucket['statute']->id,
                    'parent_rate_id' => null,
                    'parent_rate_type' => null,
                    'deleted_at' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                ]);
                $rateCount++;
            }

            // Attach all three filters via rate_modifiers
            DB::table('property_tax_rate_modifiers')->insertOrIgnore([
                ['modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter', 'modifier_id' => $filterId, 'rate_id' => $rateId, 'created_at' => now(), 'updated_at' => now()],
                ['modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter', 'modifier_id' => $propTypeFilterId, 'rate_id' => $rateId, 'created_at' => now(), 'updated_at' => now()],
                ['modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter', 'modifier_id' => $ecoFilterId, 'rate_id' => $rateId, 'created_at' => now(), 'updated_at' => now()],
            ]);
            $filterCount += 3;
        }

        $this->recordStat('estratificacion_rate_settings', $rateCount);
        $this->recordStat('estratificacion_filters', $filterCount);
        $this->recordStat('estratificacion_skipped', $skipCount);
        $this->info("    ✓ {$rateCount} consolidated rate settings, {$filterCount} filter attachments, {$skipCount} skipped");
    }

    private function migrateIgacDerivedRateSettings(): void
    {
        $this->info('  → Synthesizing IGAC-derived rate settings from historical tasa_por_mil...');

        $uvtByYear = DB::table('fiscal_unit_values')
            ->where('unit_id', 1)
            ->whereNull('deleted_at')
            ->pluck('value', 'applies_in_year')
            ->map(fn ($v) => (float) $v);

        if ($uvtByYear->isEmpty()) {
            $this->info('    ✗ No UVT values — skipping');

            return;
        }

        /**
         * Build the primary non-overlapping range partition (unit_id=1) by following the chain
         * that starts at 0 and advances by (prev.end + 1) each step, ignoring catch-all ranges
         * like 561+ or 0+ that would create overlaps.
         */
        $allRanges = DB::table('fiscal_unit_ranges')
            ->where('unit_id', 1)
            ->whereNull('deleted_at')
            ->orderBy('start')
            ->orderBy('id')
            ->get();

        $primaryRanges = [];
        $expectedNext = 0.0;
        foreach ($allRanges as $r) {
            if (abs((float) $r->start - $expectedNext) < 0.01) {
                $primaryRanges[] = $r;
                $expectedNext = $r->end !== null ? ((float) $r->end + 1) : PHP_INT_MAX;
                if ($expectedNext >= PHP_INT_MAX) {
                    break;
                }
            }
        }

        $statuteByYear = [];
        foreach (DB::table('property_tax_statutes')->get() as $statute) {
            for ($y = (int) $statute->applies_from_year; $y <= (int) ($statute->applies_to_year ?? 9999); $y++) {
                $statuteByYear[$y] = $statute;
            }
        }

        // Build coverage map: "tipoId|destinoId" → [[from, to], ...] for existing rate settings.
        // Any (tipo, destino, vigencia) already fully covered by an estratificacion-derived rate
        // setting is skipped so we never introduce overlapping range filters.
        $rateFilterClass = 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter';
        $existingCoverage = DB::select(
            "SELECT tf.values AS tipo_values, df.values AS dest_values,
                    rs.applies_from_year, rs.applies_to_year
             FROM property_tax_rate_settings rs
             JOIN property_tax_rate_modifiers rm1 ON rm1.rate_id = rs.id AND rm1.modifier_type = ?
             JOIN property_tax_rate_filters tf ON tf.id = rm1.modifier_id AND tf.type = 'property_type_matches'
             JOIN property_tax_rate_modifiers rm2 ON rm2.rate_id = rs.id AND rm2.modifier_type = ?
             JOIN property_tax_rate_filters df ON df.id = rm2.modifier_id AND df.type = 'economic_destination_matches'
             WHERE rs.type = 'property'",
            [$rateFilterClass, $rateFilterClass]
        );

        $coveredYearRanges = [];
        foreach ($existingCoverage as $row) {
            $tipoId = json_decode($row->tipo_values)[0];
            $destinoId = json_decode($row->dest_values)[0];
            $coveredYearRanges["{$tipoId}|{$destinoId}"][] = [
                'from' => (int) $row->applies_from_year,
                'to' => $row->applies_to_year !== null ? (int) $row->applies_to_year : 9999,
            ];
        }

        // Load source data into memory for a PHP-level join so the query is driver-agnostic
        // (avoids MySQL-specific CONCAT / YEAR functions that break on SQLite in tests).
        // informaciones are sorted DESC so first() returns the most-recent one at each cutoff.
        $infosByPredio = DB::connection($this->src)
            ->table('predio_informacions')
            ->whereNull('deleted_at')
            ->orderByDesc('created_at')
            ->get(['predio_id', 'predio_tipo_id', 'codigo_destino_economico_id', 'created_at'])
            ->groupBy('predio_id');

        // Two-step CDE resolution (mirrors enrichPropertyRecordDestinations):
        // some CDE rows have destino_economico_id=null (older rows created before the column existed),
        // so keying by row id directly misses those properties. Instead map id→codigo then codigo→destino_id,
        // which matches any row that shares the same destination letter code.
        $cdeIdToCode = DB::connection($this->src)
            ->table('codigo_destino_economicos')
            ->pluck('codigo', 'id');

        $cdeCodeToDestinoId = DB::connection($this->src)
            ->table('codigo_destino_economicos')
            ->whereNotNull('destino_economico_id')
            ->pluck('destino_economico_id', 'codigo')
            ->map(fn ($v) => (int) $v);

        $currentYear = now()->year;

        $avaluos = DB::connection($this->src)
            ->table('predio_avaluos')
            ->where('tasa_por_mil', '>', 0)
            ->where('valor_avaluo', '>', 0)
            ->where('vigencia', '<', $currentYear)
            ->get(['predio_id', 'vigencia', 'tasa_por_mil', 'valor_avaluo']);

        // Pass 1 – accumulate tasa votes per (vigencia, tipo, destino, range).
        $perYearBuckets = [];
        foreach ($avaluos as $row) {
            $vigencia = (int) $row->vigencia;
            $tasa = (float) $row->tasa_por_mil;

            // 3-tier informacion lookup (mirrors migratePropertyRecords so both passes agree on the same record).
            // 1. Most-recent at or before year-end (collection pre-sorted DESC).
            // 2. Oldest from fiscal year onwards (property created mid-year or IGAC import lag).
            // 3. Oldest overall (last resort; keeps rate settings consistent with property_records fallback).
            $cutoff = "{$vigencia}-12-31 23:59:59";
            $yearStart = "{$vigencia}-01-01 00:00:00";
            $predioInfos = $infosByPredio->get($row->predio_id) ?? collect();

            $info = $predioInfos->first(fn ($i) => $i->created_at <= $cutoff);

            if ($info === null) {
                $info = $predioInfos->sortBy('created_at')
                    ->first(fn ($i) => $i->created_at >= $yearStart)
                    ?? $predioInfos->sortBy('created_at')->first();
            }

            if ($info === null) {
                continue;
            }

            $ecoCodeLetter = $cdeIdToCode[$info->codigo_destino_economico_id] ?? null;
            $destinoId = $ecoCodeLetter !== null ? ($cdeCodeToDestinoId[$ecoCodeLetter] ?? 0) : 0;
            if ($destinoId === 0) {
                continue;
            }

            $tipoId = (int) $info->predio_tipo_id;

            $uvt = $uvtByYear[$vigencia] ?? null;
            if ($uvt === null) {
                continue;
            }

            if (! isset($statuteByYear[$vigencia])) {
                continue;
            }

            // Skip (tipo, destino) pairs already fully covered for this vigencia year.
            $coverageKey = "{$tipoId}|{$destinoId}";
            if (isset($coveredYearRanges[$coverageKey])) {
                $covered = false;
                foreach ($coveredYearRanges[$coverageKey] as $span) {
                    if ($vigencia >= $span['from'] && $vigencia <= $span['to']) {
                        $covered = true;
                        break;
                    }
                }
                if ($covered) {
                    continue;
                }
            }

            $scaledValue = (int) ceil((float) $row->valor_avaluo / $uvt);
            $rangeId = null;
            foreach ($primaryRanges as $range) {
                $start = (float) $range->start;
                $end = $range->end !== null ? (float) $range->end : INF;
                if ($scaledValue >= $start && $scaledValue <= $end) {
                    $rangeId = (int) $range->id;
                    break;
                }
            }
            if ($rangeId === null) {
                continue;
            }

            $bucketKey = "{$vigencia}|{$tipoId}|{$destinoId}|{$rangeId}";
            if (! isset($perYearBuckets[$bucketKey])) {
                $perYearBuckets[$bucketKey] = [
                    'vigencia' => $vigencia,
                    'tipo_id' => $tipoId,
                    'destino_id' => $destinoId,
                    'range_id' => $rangeId,
                    'statute' => $statuteByYear[$vigencia],
                    'tasa_counts' => [],
                ];
            }
            $perYearBuckets[$bucketKey]['tasa_counts'][$tasa] =
                ($perYearBuckets[$bucketKey]['tasa_counts'][$tasa] ?? 0) + 1;
        }

        // Pass 2 – pick modal tasa per bucket and consolidate matching buckets across vigencias
        // into one rate_setting spanning min→max vigencia (identical to estratificacion consolidation).
        $consolidationBuckets = [];
        foreach ($perYearBuckets as $bucket) {
            arsort($bucket['tasa_counts']);
            $tasa = (float) array_key_first($bucket['tasa_counts']);

            $key = "{$bucket['tipo_id']}|{$bucket['destino_id']}|{$bucket['range_id']}|{$bucket['statute']->id}|{$tasa}";
            if (! isset($consolidationBuckets[$key])) {
                $consolidationBuckets[$key] = [
                    'tipo_id' => $bucket['tipo_id'],
                    'destino_id' => $bucket['destino_id'],
                    'range_id' => $bucket['range_id'],
                    'statute' => $bucket['statute'],
                    'tasa' => $tasa,
                    'vigencias' => [],
                ];
            }
            $consolidationBuckets[$key]['vigencias'][] = $bucket['vigencia'];
        }

        $rateCount = 0;
        $filterCount = 0;

        foreach ($consolidationBuckets as $bucket) {
            if ($this->dryRun) {
                $rateCount++;

                continue;
            }

            $vigencias = $bucket['vigencias'];
            sort($vigencias);
            $minVigencia = $vigencias[0];
            $maxVigencia = end($vigencias);

            $now = now();
            $filterId = $this->findOrCreateFilter('appraisal_in_fiscal_unit_range', [$bucket['range_id']], $now, $now);
            $propTypeFilterId = $this->findOrCreateFilter('property_type_matches', [$bucket['tipo_id']], $now, $now);
            $ecoFilterId = $this->findOrCreateFilter('economic_destination_matches', [$bucket['destino_id']], $now, $now);

            $filterIdsSorted = collect([$filterId, $propTypeFilterId, $ecoFilterId])->sort()->values()->all();
            $rateId = null;

            $candidateIds = DB::table('property_tax_rate_settings')
                ->where('type', 'property')
                ->where('value', $bucket['tasa'])
                ->where('applies_from_year', $minVigencia)
                ->where('applies_to_year', $maxVigencia)
                ->where('statute_id', $bucket['statute']->id)
                ->pluck('id');

            foreach ($candidateIds as $candidateId) {
                $existingFilterIds = DB::table('property_tax_rate_modifiers')
                    ->where('rate_id', $candidateId)
                    ->where('modifier_type', $rateFilterClass)
                    ->pluck('modifier_id')
                    ->sort()
                    ->values()
                    ->all();

                if ($existingFilterIds === $filterIdsSorted) {
                    $rateId = $candidateId;
                    break;
                }
            }

            if ($rateId === null) {
                $rateId = DB::table('property_tax_rate_settings')->insertGetId([
                    'type' => 'property',
                    'value' => $bucket['tasa'],
                    'min_value' => null,
                    'divisor' => 1000,
                    'applies_from_year' => $minVigencia,
                    'applies_to_year' => $maxVigencia,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => true,
                    'has_interest' => true,
                    'has_interest_discount' => true,
                    'statute_id' => $bucket['statute']->id,
                    'parent_rate_id' => null,
                    'parent_rate_type' => null,
                    'deleted_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $rateCount++;
            }

            DB::table('property_tax_rate_modifiers')->insertOrIgnore([
                ['modifier_type' => $rateFilterClass, 'modifier_id' => $filterId,        'rate_id' => $rateId, 'created_at' => $now, 'updated_at' => $now],
                ['modifier_type' => $rateFilterClass, 'modifier_id' => $propTypeFilterId, 'rate_id' => $rateId, 'created_at' => $now, 'updated_at' => $now],
                ['modifier_type' => $rateFilterClass, 'modifier_id' => $ecoFilterId,      'rate_id' => $rateId, 'created_at' => $now, 'updated_at' => $now],
            ]);
            $filterCount += 3;
        }

        $this->recordStat('igac_derived_rate_settings', $rateCount);
        $this->recordStat('igac_derived_filters', $filterCount);
        $this->info("    ✓ {$rateCount} IGAC-derived rate settings, {$filterCount} filter attachments");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // USERS
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateUsers(): void
    {
        $this->info('  → Migrating users → private_users...');
        $users = DB::connection($this->src)->table('users')->get();
        $count = 0;

        foreach ($users as $user) {
            $ulid = $this->ulid();
            $this->userIdMap[(string) $user->id] = $ulid;

            if (! $this->dryRun) {
                DB::table('private_users')->updateOrInsert(
                    ['username' => $user->username],
                    [
                        'id' => $ulid,
                        'username' => $user->username,
                        'name' => $user->name,
                        'password' => $user->password,
                        'email' => null,
                        'phone_number' => null,
                        'address' => null,
                        'last_login_at' => $user->last_login_at ?? null,
                        'email_verified_at' => null,
                        'created_at' => $user->created_at ?? now(),
                        'updated_at' => $user->updated_at ?? now(),
                    ]
                );
            }
            $count++;
        }

        $this->recordStat('private_users', $count);
        $this->info("    ✓ {$count} users migrated");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // PROPERTIES
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateProperties(array $caps): void
    {
        $this->migratePredios($caps);
        $this->migratePropietarios($caps);
        $this->migratePropertyRecords($caps);
    }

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
            $deletedAt = $predio->deleted_at;
            if (! $deletedAt && isset($predio->cancelado) && $predio->cancelado) {
                $deletedAt = $predio->updated_at ?? $predio->created_at ?? now();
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

            $ulid = $this->ulid();
            $this->predioIdMap[(string) $predio->id] = $ulid;

            if (! $this->dryRun) {
                DB::table('properties')->updateOrInsert(
                    ['cadastral_code' => $cadastralCode],
                    [
                        'id' => $ulid,
                        'cadastral_code' => $cadastralCode,
                        'registration_number' => $matricula,
                        'deleted_at' => $deletedAt,
                        'created_at' => $predio->created_at ?? now(),
                        'updated_at' => $predio->updated_at ?? now(),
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

        $propietariosQuery->chunk($this->batchSize, function ($propietarios) use (&$count, &$skipCount) {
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

                $deletedAt = $row->deleted_at ?? null;
                if (! $deletedAt && isset($row->cancelado) && $row->cancelado) {
                    $deletedAt = $row->updated_at ?? now();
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
                    'identification_type' => $this->mapTipoDocumento($row->tipo_documento, $row->id),
                    'identification_number' => $row->documento,
                    'order' => $row->orden,
                    'total' => null, // computed separately
                    'is_main' => $isMain,
                    'property_id' => $propertyUlid,
                    'deleted_at' => $deletedAt,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ];
                $count++;
            }

            if (! $this->dryRun && count($inserts)) {
                DB::table('property_owners')->insertOrIgnore($inserts);
            }
        });

        $this->recordStat('property_owners', $count);
        $this->info("    ✓ {$count} property owners ({$skipCount} skipped)");
    }

    private function migratePropertyRecords(array $caps): void
    {
        $this->info('  → Migrating predio_avaluos + predio_informacions → property_records...');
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
            ? DB::connection($this->src)
                ->table('codigo_destino_economicos')
                ->whereNotNull('destino_economico_id')
                ->pluck('destino_economico_id', 'codigo')
                ->toArray()
            : [];

        // Preload stratum lookup (small table; avoids N+1 inside the chunk loop)
        $estratoMap = DB::connection($this->src)
            ->table('predio_estratos')
            ->pluck('estrato', 'id');

        // Process in predio_id order for efficient informacion lookups
        DB::connection($this->src)
            ->table('predio_avaluos')
            ->orderBy('predio_id')
            ->orderBy('vigencia')
            ->chunk($this->batchSize, function ($avaluos) use (&$count, &$skipCount, &$warnCount, $ecoCodeMap, $ecoDestIdMap, $estratoMap) {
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
                        $this->addWarning('predio_avaluos', $avaluo->id, "Sentinel tasa_por_mil={$avaluo->tasa_por_mil} on vigencia={$avaluo->vigencia}; record migrated without derived rate.");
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
                        // then oldest overall. Mirrors the same logic used in migrateIgacDerivedRateSettings so that
                        // both passes select the same informacion for the same (predio, vigencia) pair.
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
                            $propertyUlid2 = $this->predioIdMap[(string) $avaluo->predio_id] ?? null;
                            if ($propertyUlid2) {
                                $inserts[] = [
                                    'id' => $this->ulid(),
                                    'fiscal_year' => $avaluo->vigencia,
                                    'address' => '',
                                    'appraisal_value' => $avaluo->valor_avaluo,
                                    'stratum' => null,
                                    'hectares' => 0,
                                    'square_meters' => 0,
                                    'built_area' => 0,
                                    'property_id' => $propertyUlid2,
                                    'property_type_id' => null,
                                    'economic_destination_code' => null,
                                    'economic_destination_id' => null,
                                    'paid_at' => null,
                                    'deleted_at' => null,
                                    'created_at' => $avaluo->created_at ?? now(),
                                    'updated_at' => $avaluo->updated_at ?? now(),
                                ];
                                $count++;
                            }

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
                        'property_id' => $propertyUlid,
                        'property_type_id' => $info->predio_tipo_id,
                        'economic_destination_code' => $ecoCodeLetter,
                        'economic_destination_id' => $ecoDestId,
                        'paid_at' => ($avaluo->pagado ?? false) ? ($avaluo->updated_at ?? now()) : null,
                        'deleted_at' => null,
                        'created_at' => $avaluo->created_at ?? now(),
                        'updated_at' => $avaluo->updated_at ?? now(),
                    ];
                    $count++;
                }

                if (! $this->dryRun && count($inserts)) {
                    DB::table('property_records')->insertOrIgnore($inserts);
                }
            });

        $this->recordStat('property_records', $count);
        $this->recordStat('property_records_skipped', $skipCount);
        $this->recordStat('property_records_warnings', $warnCount);
        $this->info("    ✓ {$count} property records ({$skipCount} skipped, {$warnCount} warnings)");
    }

    private function enrichPropertyRecordDestinations(array $caps): void
    {
        if (! ($caps['codigo_destino_economicos.destino_economico_id'] ?? false)) {
            $this->info('  → Skipping property destination enrichment (destino_economico_id column not present in source).');

            return;
        }

        $this->info('  → Enriching property_records.economic_destination_id from codigo_destino_economicos mapping...');

        $ecoDestIdMap = DB::connection($this->src)
            ->table('codigo_destino_economicos')
            ->whereNotNull('destino_economico_id')
            ->pluck('destino_economico_id', 'codigo')
            ->toArray();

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
            $updated += DB::table('property_records')
                ->whereNull('economic_destination_id')
                ->where('economic_destination_code', $code)
                ->update(['economic_destination_id' => $destId]);
        }

        $this->recordStat('property_records_destination_enriched', $updated);
        $this->info("    ✓ {$updated} property records enriched with economic_destination_id.");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // DOCUMENTS
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateDocuments(): void
    {
        $this->migrateInvoices();
        $this->migratePaymentTransactions();
        $this->migrateAccountStatements();
        $this->migrateClearanceCertificates();
        $this->migrateForgiveness();
    }

    private function migrateInvoices(): void
    {
        $this->info('  → Migrating factura_predials → property_tax_invoices + assessments...');
        $invoiceCount = 0;
        $assessmentCount = 0;

        DB::connection($this->src)
            ->table('factura_predials')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($rows) use (&$invoiceCount, &$assessmentCount) {
                foreach ($rows as $row) {
                    $data = json_decode($row->data, true) ?? [];
                    $liquidacion = $data['liquidacion'] ?? [];
                    $vigencias = $liquidacion['vigencias'] ?? [];

                    // years: integer array of fiscal years covered by this invoice
                    $years = array_values(array_map(fn ($v) => (int) $v['vigencia'], $vigencias));

                    // barcode_string lives nested under barcode.human in v0.1
                    $barcodeString = $data['barcode']['human'] ?? $data['barcode_string'] ?? '';

                    // real invoice total is in liquidacion, not top-level "total" (which is owner count)
                    $amount = (float) ($liquidacion['total_liquidacion'] ?? $data['totales']['liquidacion'] ?? 0);
                    $dueDate = $data['pague_hasta'] ?? null;

                    // If pague_hasta is absent or more than 10 years in the past, fall back to resolver
                    if ($dueDate !== null) {
                        $parsedDate = Carbon::parse($dueDate);
                        if ($parsedDate->lt($this->migrationDate->copy()->subYears(10))) {
                            $dueDate = null; // treat as invalid, fall back
                        }
                    }

                    if (! $this->dryRun) {
                        $invoiceId = DB::table('property_tax_invoices')->where('consecutive', $row->id)->value('id') ?? $this->ulid();

                        $predioIdForInvoice = (int) ($liquidacion['predio_id'] ?? 0);
                        $propertyIdForInvoice = $predioIdForInvoice > 0 ? ($this->predioIdMap[(string) $predioIdForInvoice] ?? null) : null;

                        $firstYear = $years[0] ?? 0;
                        $statute = DB::table('property_tax_statutes')
                            ->where('applies_from_year', '<=', $firstYear)
                            ->where(fn ($q) => $q->where('applies_to_year', '>=', $firstYear)->orWhereNull('applies_to_year'))
                            ->orderByDesc('applies_from_year')
                            ->first();

                        if (! $statute || $statute->administrative_charge === null) {
                            $this->addWarning('property_tax_invoices', $row->id, "No administrative_charge for statute covering year {$firstYear}");
                        }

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
                                'paid_at' => ($data['factura_pagada'] ?? false) ? ($row->updated_at ?? now()) : null,
                                'deleted_at' => $row->deleted_at ?? null,
                                'created_at' => $row->created_at ?? now(),
                                'updated_at' => $row->updated_at ?? now(),
                                'administrative_charge' => $statute?->administrative_charge,
                            ],
                        );

                        $assessmentCount += $this->createAssessmentsFromVigencias(
                            vigencias: $vigencias,
                            predioId: (int) ($liquidacion['predio_id'] ?? 0),
                            assessableType: 'App\\Private\\Models\\Treasury\\PropertyTax\\Invoice',
                            assessableId: $invoiceId,
                            createdAt: $row->created_at ?? now(),
                        );

                        if ($dueDate === null) {
                            // Load assessments as Eloquent models for the resolver
                            $eloquentAssessments = Assessment::where('assessable_id', $invoiceId)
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

        $this->recordStat('property_tax_invoices', $invoiceCount);
        $this->recordStat('property_tax_invoices_assessments', $assessmentCount);
        $this->info("    ✓ {$invoiceCount} invoices, {$assessmentCount} assessments");
    }

    /**
     * Convert v0.1 liquidacion.vigencias into v0.2 property_tax_assessments + details.
     *
     * Each vigencia entry represents one fiscal year's calculation snapshot.
     * The predioId is the v0.1 integer FK; rate_id is resolved from the migrated
     * property_tax_rate_settings by type + year range.
     */
    private function createAssessmentsFromVigencias(
        array $vigencias,
        int $predioId,
        string $assessableType,
        string $assessableId,
        mixed $createdAt,
    ): int {
        $count = 0;
        $propertyUlid = $this->predioIdMap[(string) $predioId] ?? null;

        if (! $propertyUlid) {
            // Predio was skipped (empty duplicate) — assessment silently skipped
            $this->logInfo("No property mapping for predio_id={$predioId}; skipping assessments.");

            return 0;
        }

        // Delete existing assessments (and their details) so re-runs don't create duplicates.
        // The link is via the pivot table, not the stale assessable morph columns.
        $existingIds = DB::table('property_tax_assessments_documents')
            ->where('document_type', $assessableType)
            ->where('document_id', $assessableId)
            ->pluck('assessment_id');
        if ($existingIds->isNotEmpty()) {
            DB::table('property_tax_assessment_details')->whereIn('assessment_id', $existingIds)->delete();
            DB::table('property_tax_assessments_documents')->whereIn('assessment_id', $existingIds)->delete();
            DB::table('property_tax_assessments')->whereIn('id', $existingIds)->delete();
        }

        $processedYears = [];

        foreach ($vigencias as $vigencia) {
            $year = (int) $vigencia['vigencia'];

            // Skip duplicate years within the same document (v0.1 data quality issue)
            if (isset($processedYears[$year])) {
                continue;
            }
            $processedYears[$year] = true;

            $record = DB::table('property_records')
                ->where('property_id', $propertyUlid)
                ->where('fiscal_year', $year)
                ->first();

            if (! $record) {
                // No avaluo for this year — find the closest available record as a proxy
                $record = DB::table('property_records')
                    ->where('property_id', $propertyUlid)
                    ->orderByRaw('ABS(CAST(fiscal_year AS SIGNED) - ?)', [$year])
                    ->first();

                if (! $record) {
                    $this->logInfo("No property_record for property={$propertyUlid} year={$year}; skipping.");

                    continue;
                }
            }

            $statute = DB::table('property_tax_statutes')
                ->where('applies_from_year', '<=', $year)
                ->where(fn ($q) => $q->where('applies_to_year', '>=', $year)->orWhereNull('applies_to_year'))
                ->orderByDesc('applies_from_year')
                ->first();

            if (! $statute) {
                $this->logInfo("No statute for year={$year}; skipping assessment for predio_id={$predioId}.");

                continue;
            }

            $predial = (float) ($vigencia['predial'] ?? 0);
            $bomberil = (float) ($vigencia['bomberil'] ?? 0);
            $ambiental = (float) ($vigencia['ambiental'] ?? 0);
            $alumbrado = (float) ($vigencia['alumbrado'] ?? 0);
            $diasMora = (float) ($vigencia['dias_mora'] ?? 0);

            $assessmentId = $this->ulid();

            DB::table('property_tax_assessments')->insert([
                'id' => $assessmentId,
                'fiscal_year' => $year,
                'total_value' => $predial + $bomberil + $ambiental + $alumbrado,
                'total_interest' => (float) ($vigencia['total_intereses'] ?? 0) ?: null,
                'total_incentive_discount' => (float) ($vigencia['predial_descuento'] ?? 0) ?: null,
                'total_interest_discount' => (float) ($vigencia['descuento_intereses'] ?? 0) ?: null,
                'total' => (float) ($vigencia['total_liquidacion'] ?? 0),
                'days_of_delay' => $diasMora > 0 ? $diasMora : null,
                'record_id' => $record->id,
                'statute_id' => $statute->id,
                'incentive_discount_id' => null,
                'interest_discount_id' => null,
                'created_at' => $createdAt,
                'updated_at' => now(),
            ]);

            DB::table('property_tax_assessments_documents')->insert([
                'assessment_id' => $assessmentId,
                'document_type' => $assessableType,
                'document_id' => $assessableId,
                'created_at' => $createdAt,
                'updated_at' => now(),
            ]);

            // Details per rate type — only for types with a non-zero amount
            $typeDetails = [
                'property' => ['value' => $predial,   'interest' => (float) ($vigencia['predial_intereses'] ?? 0),   'incentive_discount' => (float) ($vigencia['predial_descuento'] ?? 0),   'interest_discount' => (float) ($vigencia['predial_descuento_intereses'] ?? 0)],
                'fire_department' => ['value' => $bomberil,  'interest' => (float) ($vigencia['bomberil_intereses'] ?? 0),  'incentive_discount' => 0.0, 'interest_discount' => (float) ($vigencia['bomberil_descuento_intereses'] ?? 0)],
                'environmental' => ['value' => $ambiental, 'interest' => (float) ($vigencia['ambiental_intereses'] ?? 0), 'incentive_discount' => 0.0, 'interest_discount' => (float) ($vigencia['ambiental_descuento_intereses'] ?? 0)],
                'street_lighting' => ['value' => $alumbrado, 'interest' => 0.0, 'incentive_discount' => 0.0, 'interest_discount' => 0.0],
            ];

            foreach ($typeDetails as $type => $amounts) {
                if ($amounts['value'] <= 0 && $amounts['interest'] <= 0) {
                    continue;
                }

                $rateId = DB::table('property_tax_rate_settings')
                    ->where('type', $type)
                    ->where('applies_from_year', '<=', $year)
                    ->where(fn ($q) => $q->where('applies_to_year', '>=', $year)->orWhereNull('applies_to_year'))
                    ->value('id');

                if (! $rateId) {
                    if ($type === 'property') {
                        // Derive implied rate_setting from predio_avaluo.tasa_por_mil
                        $tasa = DB::connection($this->src)
                            ->table('predio_avaluos')
                            ->where('predio_id', $predioId)
                            ->where('vigencia', $year)
                            ->whereNull('deleted_at')
                            ->value('tasa_por_mil');

                        if ($tasa !== null && $tasa > 0) {
                            $tasaKey = (string) $tasa;
                            $rateId = $this->impliedRateMap[$tasaKey][$year]
                                ?? $this->findOrCreateImpliedRateSetting((float) $tasa, $year, $statute, $createdAt);
                            $this->impliedRateMap[$tasaKey][$year] = $rateId;
                        } else {
                            // tasa_por_mil=-1 or missing — skip silently
                            continue;
                        }
                    } else {
                        $this->logInfo("No rate_setting for type={$type} year={$year}; skipping detail.");

                        continue;
                    }
                }

                $detailTotal = max(0.0,
                    $amounts['value']
                    - $amounts['incentive_discount']
                    + $amounts['interest']
                    - $amounts['interest_discount']
                );

                DB::table('property_tax_assessment_details')->insert([
                    'id' => $this->ulid(),
                    'type' => $type,
                    'value' => $amounts['value'],
                    'interest' => $amounts['interest'] ?: null,
                    'incentive_discount' => $amounts['incentive_discount'] ?: null,
                    'interest_discount' => $amounts['interest_discount'] ?: null,
                    'total' => $detailTotal,
                    'rate_id' => $rateId,
                    'assessment_id' => $assessmentId,
                    'created_at' => $createdAt,
                    'updated_at' => now(),
                ]);
            }

            $count++;
        }

        return $count;
    }

    private function migratePaymentTransactions(): void
    {
        // v0.1 predial_transactions has no direct v0.2 equivalent.
        // The v0.2 schema uses the generic electronic_payments morph table instead.
        // Payment transaction history is preserved inside factura_predials JSON blobs (migrated via migrateInvoices).
        $this->info('  → Skipping predial_transactions (no direct v0.2 target; data preserved in invoice JSON).');
    }

    private function migrateAccountStatements(): void
    {
        $this->info('  → Migrating estado_cuentas → property_tax_account_statements...');
        $count = 0;
        $assessmentCount = 0;

        DB::connection($this->src)
            ->table('estado_cuentas')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($rows) use (&$count, &$assessmentCount) {
                foreach ($rows as $row) {
                    $stmtData = json_decode($row->data, true) ?? [];
                    $stmtLiquidacion = $stmtData['liquidacion'] ?? [];
                    $stmtVigencias = $stmtLiquidacion['vigencias'] ?? [];
                    $years = array_values(array_map(fn ($v) => (int) $v['vigencia'], $stmtVigencias));
                    $firstYear = $years[0] ?? (int) ($row->created_at ? Carbon::parse($row->created_at)->year : now()->year);

                    $statute = DB::table('property_tax_statutes')
                        ->where('applies_from_year', '<=', $firstYear)
                        ->where(fn ($q) => $q->where('applies_to_year', '>=', $firstYear)->orWhereNull('applies_to_year'))
                        ->orderByDesc('applies_from_year')
                        ->first();

                    $validBefore = $row->created_at ?? now();
                    if ($statute !== null) {
                        $interestMonth = (int) ($statute->interest_start_month ?? 1);
                        $validBefore = Carbon::create($firstYear, $interestMonth)->startOfMonth()->subDay()
                            ->addDays((int) ($statute->due_date_offset ?? 0))
                            ->toDateString();
                    }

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
                                'valid_before' => $validBefore,
                                'ip' => $row->ip,
                                'administrative_charge' => $statute?->administrative_charge,
                                'deleted_at' => null, // no deleted_at in v0.1 estado_cuentas
                                'created_at' => $row->created_at ?? now(),
                                'updated_at' => $row->updated_at ?? now(),
                            ]
                        );

                        $assessmentCount += $this->createAssessmentsFromVigencias(
                            vigencias: $stmtVigencias,
                            predioId: $stmtPredioId,
                            assessableType: 'App\\Private\\Models\\Treasury\\PropertyTax\\AccountStatement',
                            assessableId: $stmtId,
                            createdAt: $row->created_at ?? now(),
                        );
                    }
                    $count++;
                }
            });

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

        DB::connection($this->src)
            ->table('paz_y_salvos')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($rows) use (&$count) {
                $inserts = [];
                foreach ($rows as $row) {
                    $inserts[] = [
                        'id' => $this->ulid(),
                        'ip' => $row->ip ?? null,
                        'private_user_id' => isset($row->user_id) ? ($this->userIdMap[(string) $row->user_id] ?? null) : null,
                        'deleted_at' => $row->deleted_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
                    ];
                    $count++;
                }

                if (! $this->dryRun && $inserts) {
                    DB::table('property_tax_clearance_certificates')->insertOrIgnore($inserts);
                }
            });

        $this->recordStat('property_tax_clearance_certificates', $count);
        $this->info("    ✓ {$count} clearance certificates");
    }

    private function migrateForgiveness(): void
    {
        $this->info('  → Migrating prescripcions → property_tax_forgiveness...');
        $count = 0;

        $rows = DB::connection($this->src)->table('prescripcions')->get();
        $inserts = [];
        foreach ($rows as $row) {
            $inserts[] = [
                'id' => $this->ulid(),
                'reason' => $row->resolucion,
                'ip' => $row->ip ?? null,
                'forgiven_at' => $row->fecha ?? null,
                'deleted_at' => $row->deleted_at ?? null,
                'created_at' => $row->created_at ?? now(),
                'updated_at' => $row->updated_at ?? now(),
            ];
            $count++;
        }

        if (! $this->dryRun && $inserts) {
            DB::table('property_tax_forgiveness')->insertOrIgnore($inserts);
        }

        $this->recordStat('property_tax_forgiveness', $count);
        $this->info("    ✓ {$count} forgiveness records");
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
                        'finished_at' => $row->finished_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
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
                        'date' => $detail->date ?? $detail->fecha ?? null,
                        'cadastral_code' => $detail->cadastral_code ?? $detail->codigo_catastro ?? null,
                        'property_type' => $detail->property_type ?? $detail->tipo_predio ?? null,
                        'owner_order' => $detail->owner_order ?? $detail->orden_propietario ?? null,
                        'owner_total' => $detail->owner_total ?? $detail->total_propietarios ?? null,
                        'stratum' => $detail->stratum ?? $detail->estrato ?? null,
                        'owner_name' => $detail->owner_name ?? $detail->nombre_propietario ?? null,
                        'document_type' => $detail->document_type ?? $detail->tipo_documento ?? null,
                        'document' => $detail->document ?? $detail->documento ?? null,
                        'address' => $detail->address ?? $detail->direccion ?? null,
                        'economic_destination' => $detail->economic_destination ?? $detail->destino_economico ?? null,
                        'hectares' => $detail->hectares ?? $detail->hectareas ?? null,
                        'square_meters' => $detail->square_meters ?? $detail->metros_cuadrados ?? null,
                        'constructed_area' => $detail->constructed_area ?? $detail->area_construida ?? null,
                        'appraisal_value' => $detail->appraisal_value ?? $detail->avaluo ?? $detail->valor_avaluo ?? null,
                        'created_at' => $detail->created_at ?? now(),
                        'updated_at' => $detail->updated_at ?? now(),
                    ];
                    $detailCount++;
                }
                if (! $this->dryRun && count($inserts)) {
                    DB::table('property_data_import_result_details')->insertOrIgnore($inserts);
                }
            });

        $this->recordStat('property_data_import_results', $count);
        $this->recordStat('property_data_import_result_details', $detailCount);
        $this->info("    ✓ {$count} import results, {$detailCount} details");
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

        // Check 4: All property_tax_rate_settings have valid statute_id
        $missingStatutes = DB::table('property_tax_rate_settings as rs')
            ->leftJoin('property_tax_statutes as s', 'rs.statute_id', '=', 's.id')
            ->whereNull('s.id')
            ->count();
        if ($missingStatutes > 0) {
            $this->addWarning('integrity', 'property_tax_rate_settings', "{$missingStatutes} settings with invalid statute_id");
        } else {
            $this->info('  ✓ All rate settings have valid statute_id');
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
        try {
            if (! $this->dryRun) {
                DB::transaction($fn);
            } else {
                $fn();
            }
            $this->info('  ✓ Section complete.');
        } catch (Throwable $e) {
            $this->error("  ✗ Section failed: {$e->getMessage()}");
            $this->addWarning($label, 'section', $e->getMessage());
            Log::error("DFU section '{$label}' failed", ['exception' => $e]);
        }
    }

    private function insertRateSetting(array $data): ?int
    {
        if ($this->dryRun) {
            return null;
        }

        return DB::table('property_tax_rate_settings')->insertGetId($data);
    }

    private function attachLegacyNormCap(?int $rateId, bool $enabled, float $percentage, mixed $createdAt, mixed $updatedAt): void
    {
        if ($this->dryRun || ! $enabled || $rateId === null) {
            return;
        }

        $capId = DB::table('property_tax_rate_caps')->insertGetId([
            'type' => 'prev_amount_percentage',
            'values' => json_encode([$percentage]),
            'deleted_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);

        DB::table('property_tax_rate_modifiers')->insertOrIgnore([
            'modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateCap',
            'modifier_id' => $capId,
            'rate_id' => $rateId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function attachLawCaps(int $statuteId, mixed $createdAt, mixed $updatedAt): void
    {
        if ($this->dryRun) {
            return;
        }

        $law44Id = DB::table('property_tax_rate_caps')->insertGetId([
            'type' => 'law44_of_1990',
            'values' => json_encode([]),
            'deleted_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);

        $law1995Id = DB::table('property_tax_rate_caps')->insertGetId([
            'type' => 'law1995_of_2019',
            'values' => json_encode([]),
            'deleted_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);

        $rateIds = DB::table('property_tax_rate_settings')
            ->where('statute_id', $statuteId)
            ->where('type', 'property')
            ->pluck('id');

        $modifiers = [];
        foreach ($rateIds as $rateId) {
            $modifiers[] = [
                'modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateCap',
                'modifier_id' => $law44Id,
                'rate_id' => $rateId,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            $modifiers[] = [
                'modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateCap',
                'modifier_id' => $law1995Id,
                'rate_id' => $rateId,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (! empty($modifiers)) {
            DB::table('property_tax_rate_modifiers')->insertOrIgnore($modifiers);
        }
    }

    private function attachAllStatuteLawCaps(): void
    {
        if ($this->dryRun) {
            return;
        }

        $this->info('  → Attaching law caps to all property rate settings...');
        $statutes = DB::table('property_tax_statutes')->get();

        foreach ($statutes as $statute) {
            $this->attachLawCaps(
                statuteId: $statute->id,
                createdAt: $statute->created_at ?? now(),
                updatedAt: $statute->updated_at ?? now(),
            );
        }
    }

    private function findOrCreateFilter(string $type, array $values, mixed $createdAt, mixed $updatedAt): int
    {
        $valuesJson = json_encode(array_values($values));

        $existing = DB::table('property_tax_rate_filters')
            ->where('type', $type)
            ->where('values', $valuesJson)
            ->value('id');

        if ($existing !== null) {
            return $existing;
        }

        return DB::table('property_tax_rate_filters')->insertGetId([
            'type' => $type,
            'values' => $valuesJson,
            'deleted_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);
    }

    private function findOrCreateImpliedRateSetting(float $tasa, int $year, object $statute, mixed $createdAt): int
    {
        return DB::table('property_tax_rate_settings')->insertGetId([
            'type' => 'property',
            'value' => $tasa,
            'min_value' => null,
            'divisor' => 1000,
            'applies_from_year' => $year,
            'applies_to_year' => $year,
            'applies_from_month' => 1,
            'applies_to_month' => null,
            'has_incentive_discount' => true,
            'has_interest' => true,
            'has_interest_discount' => true,
            'statute_id' => $statute->id,
            'parent_rate_id' => null,
            'parent_rate_type' => null,
            'deleted_at' => null,
            'created_at' => $createdAt,
            'updated_at' => now(),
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

    private function mapTipoDocumento(?string $tipo, $rowId): string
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
        // Unknown type — warn and default to cc (most common Colombian ID type)
        $this->addWarning('predio_propietarios', $rowId, "Unknown tipo_documento='{$tipo}'; defaulting to 'cc'.");

        return 'cc';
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

    private function sourceHasTable(string $table): bool
    {
        return DB::connection($this->src)->getSchemaBuilder()->hasTable($table);
    }

    private function addWarning(string $entity, $id, string $message): void
    {
        $this->warnings[] = compact('entity', 'id', 'message');
        if ($this->getOutput()->isVerbose()) {
            $this->warn("    ⚠ [{$entity}#{$id}] {$message}");
        }
        if (! $this->dryRun) {
            DB::table('dfu_migration_log')->insert([
                'section' => $entity,
                'entity' => $entity,
                'v0_1_id' => (string) $id,
                'v0_2_id' => null,
                'status' => 'warning',
                'message' => $message,
                'created_at' => now(),
            ]);
        }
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
            $this->warn("⚠  {$warnCount} warnings emitted. Review dfu_migration_log for details.");
        } else {
            $this->info('✓  No warnings. Migration completed cleanly.');
        }

        if ($this->dryRun) {
            $this->warn('[DRY RUN] No data was written. Remove --dry-run to execute.');
        }
    }
}
