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
        {--source-db-prefix= : In central mode, prepend this to each v0.1 tenant UUID to resolve the local DB name, e.g. "tenant" gives tenant<uuid> — overrides embedded financiero_db credentials}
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
        $existing = Tenant::query()->where('data->legacy_database_credentials->v1_id', $v1Id)->first();
        if ($existing) {
            $this->info("  ✓ Tenant already migrated → v0.2 id: {$existing->id}");

            return $existing;
        }

        $nit = $data['nit'] ?? null;
        [$identNumber, $identType] = $this->parseNit($nit);

        $attrs = [
            'name' => $data['nombre'] ?? 'Sin nombre',
            'department' => $data['departamento'] ?? '',
            'entity' => $data['entidad'] ?? null,
            'identification_number' => $identNumber,
            'identification_type' => $identType,
            'slogan' => $data['lema'] ?? null,
            'address' => $data['direccion'] ?? null,
            'email' => $data['correo'] ?? null,
            'website' => $data['pagina'] ?? null,
            'phone_number' => $data['telefono'] ?? null,
            'bank_account' => $data['cuentaBanco'] ?? null,
        ];

        // Store v0.1 credentials in legacy_database_credentials for future legacyDatabase() use
        $legacyCreds = array_merge(
            $data['financiero_db'] ?? [],
            ['v1_id' => $v1Id],
        );

        if ($this->dryRun) {
            $name = $attrs['name'];
            $this->info("  [DRY RUN] Would create tenant: {$name} (v0.1 id: {$v1Id})");

            return null;
        }

        try {
            $tenant = Tenant::create(array_merge($attrs, [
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
     * Parse a Colombian NIT string ("800103318-1") into [number, type].
     */
    private function parseNit(?string $nit): array
    {
        if (! $nit) {
            return [null, null];
        }
        // Strip the check digit suffix if present (e.g. "800103318-1" → "800103318")
        $number = preg_replace('/-\d+$/', '', trim($nit));

        return [$number ?: null, $number ? 'nit' : null];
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
            'Incentive Discounts' => fn () => $this->migrateIncentiveDiscounts(),
            'Users' => fn () => $this->migrateUsers(),
            'Properties' => fn () => $this->migrateProperties($caps),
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
            $table->string('v1_id')->nullable();
            $table->string('v2_id')->nullable();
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
                DB::table('currency_units')->updateOrInsert(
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
                DB::table('currency_unit_values')->updateOrInsert(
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

        // Ranges (rango_avaluos → currency_unit_ranges)
        $ranges = DB::connection($this->src)->table('rango_avaluos')->get();
        foreach ($ranges as $row) {
            if (! $this->dryRun) {
                DB::table('currency_unit_ranges')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        'name' => null, // v0.1 has no name field
                        'start' => $row->desde,
                        'end' => $row->hasta,
                        'unit_id' => $row->unidad_monetaria_id,
                        'deleted_at' => $row->deleted_at ?? null,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
                    ]
                );
            }
        }

        $this->recordStat('currency_units', count($units));
        $this->recordStat('currency_unit_values', count($values));
        $this->recordStat('currency_unit_ranges', count($ranges));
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

    private function migrateIncentiveDiscounts(): void
    {
        $this->info('  → Migrating incentive discounts...');
        $rows = DB::connection($this->src)->table('descuentos')->get();
        $count = 0;

        foreach ($rows as $row) {
            if (! $this->dryRun) {
                DB::table('property_tax_incentive_discounts')->updateOrInsert(
                    ['id' => $row->id],
                    [
                        // Note: es_nacional distinction is lost — both types migrate as-is.
                        // The 'hasta' field is the month deadline for the discount.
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
            }

            if (! $row->es_nacional) {
                $this->warn("    ⚠ Descuento id={$row->id} is local (es_nacional=0); migrated as incentive_discount but distinction is lost.");
            }
            $count++;
        }

        $this->recordStat('property_tax_incentive_discounts', $count);
        $this->info("    ✓ {$count} incentive discounts");
    }

    // ═══════════════════════════════════════════════════════════════════════
    // TAX SETTINGS
    // ═══════════════════════════════════════════════════════════════════════

    private function migrateTaxSettings(): void
    {
        $this->migrateStatutes();
        $this->migrateRateSettings();
        $this->migrateStratificacionRates();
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

    private function migrateRateSettings(): void
    {
        $this->info('  → Migrating rate settings from estatutos...');
        $estatutos = DB::connection($this->src)->table('estatutos')->whereNull('deleted_at')->get();
        $rateCount = 0;
        $interestDiscountCount = 0;

        foreach ($estatutos as $estatuto) {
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
                    'created_at' => $estatuto->created_at ?? now(),
                    'updated_at' => $estatuto->updated_at ?? now(),
                ]);
                $rateCount++;

                // Create interest discount record for bomberil if applicable
                if ($hasInterestDiscount && ! $this->dryRun) {
                    // desc_intereses_bomberil is a percentage discount on interest
                    DB::table('property_tax_interest_discounts')->insertOrIgnore([[
                        'value' => $estatuto->desc_intereses_bomberil,
                        'applies_from_year' => $estatuto->vigencia_desde,
                        'applies_to_year' => $estatuto->vigencia_hasta,
                        'deleted_at' => null,
                        'created_at' => $estatuto->created_at ?? now(),
                        'updated_at' => $estatuto->updated_at ?? now(),
                    ]]);
                    $interestDiscountCount++;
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
                    'created_at' => $estatuto->created_at ?? now(),
                    'updated_at' => $estatuto->updated_at ?? now(),
                ]);
                $rateCount++;
            }

            // ─── Street lighting rate ─────────────────────────────────────
            if ($estatuto->alumbrado) {
                $this->insertRateSetting([
                    'type' => 'street_lighting',
                    'value' => $estatuto->alumbrado_tasa,
                    'min_value' => null,
                    'divisor' => ($estatuto->alumbrado_tarifa ?? false) ? 100 : 1000,
                    'applies_from_year' => $estatuto->vigencia_desde,
                    'applies_to_year' => $estatuto->vigencia_hasta,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => false,
                    'has_interest' => false, // alumbrado typically has no interest
                    'has_interest_discount' => false,
                    'statute_id' => $estatuto->id,
                    'parent_rate_id' => null,
                    'deleted_at' => null,
                    'created_at' => $estatuto->created_at ?? now(),
                    'updated_at' => $estatuto->updated_at ?? now(),
                ]);
                $rateCount++;
            }

            $migratedStatute = DB::table('property_tax_statutes')
                ->where('applies_from_year', $estatuto->vigencia_desde)
                ->where('applies_to_year', $estatuto->vigencia_hasta)
                ->first();

            if ($migratedStatute && ! $this->dryRun) {
                $this->attachLawCaps(
                    statuteId: $migratedStatute->id,
                    createdAt: $estatuto->created_at ?? now(),
                    updatedAt: $estatuto->updated_at ?? now(),
                );
            }
        }

        $this->recordStat('property_tax_rate_settings_from_estatutos', $rateCount);
        $this->recordStat('property_tax_interest_discounts', $interestDiscountCount);
        $this->info("    ✓ {$rateCount} rate settings, {$interestDiscountCount} interest discounts");
    }

    private function migrateStratificacionRates(): void
    {
        $this->info('  → Migrating estratificaciones as rate settings + filters...');

        /**
         * v0.1 estratificaciones: each row = (vigencia, predio_tipo, destino_eco, tarifa_type, tarifa_id, tasa)
         * tarifa_type determines filter type:
         *   App\Models\Tesoreria\PredioEstrato  → stratum_matches filter
         *   App\Models\Tesoreria\RangoAvaluo    → appraisal_in_currency_unit_range filter
         */
        $estratificaciones = DB::connection($this->src)
            ->table('estratificacions')
            ->whereNull('deleted_at')
            ->orderBy('vigencia')
            ->orderBy('predio_tipo_id')
            ->orderBy('destino_economico_id')
            ->get();

        $rateCount = 0;
        $filterCount = 0;
        $skipCount = 0;

        // RangoAvaluo: each tarifa_id (range) has its own tasa — one rate setting per range.
        // PredioEstrato: multiple strata can share a tasa — group them into one rate setting.
        $grouped = $estratificaciones->groupBy(function ($e) {
            $filterType = $this->resolveFilterType($e->tarifa_type);

            return $filterType === 'appraisal_in_currency_unit_range'
                ? "{$e->vigencia}_{$e->predio_tipo_id}_{$e->destino_economico_id}_{$e->tarifa_type}_{$e->tarifa_id}"
                : "{$e->vigencia}_{$e->predio_tipo_id}_{$e->destino_economico_id}_{$e->tarifa_type}";
        });

        foreach ($grouped as $key => $group) {
            $first = $group->first();

            // Find the applicable statute for this vigencia
            $statute = DB::table('property_tax_statutes')
                ->where('applies_from_year', '<=', $first->vigencia)
                ->where('applies_to_year', '>=', $first->vigencia)
                ->first();

            if (! $statute) {
                $this->addWarning('estratificacions', $key,
                    "No statute found for vigencia={$first->vigencia}; skipping group");
                $skipCount += $group->count();

                continue;
            }

            // Determine filter type
            $filterType = $this->resolveFilterType($first->tarifa_type);
            if (! $filterType) {
                $this->addWarning('estratificacions', $key,
                    "Unknown tarifa_type: {$first->tarifa_type}; skipping");
                $skipCount += $group->count();

                continue;
            }

            // Build filter values array
            $filterValues = $group->map(fn ($e) => $this->resolveFilterValue($filterType, $e))->filter()->values();

            if (! $this->dryRun) {
                // Create filter
                $filterId = DB::table('property_tax_rate_filters')->insertGetId([
                    'type' => $filterType,
                    'values' => json_encode($filterValues),
                    'deleted_at' => null,
                    'created_at' => $first->created_at ?? now(),
                    'updated_at' => $first->updated_at ?? now(),
                ]);
                $filterCount++;

                $tasa = $first->tasa;

                $rateId = DB::table('property_tax_rate_settings')->insertGetId([
                    'type' => 'property', // estratificaciones are always predial-related
                    'value' => $tasa,
                    'min_value' => null,
                    'divisor' => 1000,
                    'applies_from_year' => $first->vigencia,
                    'applies_to_year' => $first->vigencia,
                    'applies_from_month' => 1,
                    'applies_to_month' => null,
                    'has_incentive_discount' => true,
                    'has_interest' => true,
                    'has_interest_discount' => true,
                    'statute_id' => $statute->id,
                    'parent_rate_id' => null,
                    'parent_rate_type' => null,
                    'deleted_at' => null,
                    'created_at' => $first->created_at ?? now(),
                    'updated_at' => $first->updated_at ?? now(),
                ]);
                $rateCount++;

                // Attach primary stratum/range filter via polymorphic rate_modifiers
                DB::table('property_tax_rate_modifiers')->insert([
                    'modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter',
                    'modifier_id' => $filterId,
                    'rate_id' => $rateId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Add property type filter
                $propTypeFilterId = DB::table('property_tax_rate_filters')->insertGetId([
                    'type' => 'property_type_matches',
                    'values' => json_encode([$first->predio_tipo_id]),
                    'deleted_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('property_tax_rate_modifiers')->insert([
                    'modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter',
                    'modifier_id' => $propTypeFilterId,
                    'rate_id' => $rateId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Add economic destination filter
                $ecoFilterId = DB::table('property_tax_rate_filters')->insertGetId([
                    'type' => 'economic_destination_matches',
                    'values' => json_encode([$first->destino_economico_id]),
                    'deleted_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('property_tax_rate_modifiers')->insert([
                    'modifier_type' => 'App\\Private\\Models\\Treasury\\PropertyTax\\RateFilter',
                    'modifier_id' => $ecoFilterId,
                    'rate_id' => $rateId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $filterCount += 2;
            }
        }

        $this->recordStat('estratificacion_rate_settings', $rateCount);
        $this->recordStat('estratificacion_filters', $filterCount);
        $this->recordStat('estratificacion_skipped', $skipCount);
        $this->info("    ✓ {$rateCount} rate settings, {$filterCount} filters, {$skipCount} skipped");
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
                $this->addWarning('predios', $predio->id,
                    "Duplicate active cadastral_code={$cadastralCode}; skipping duplicate.");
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

        // Preload stratum lookup (small table; avoids N+1 inside the chunk loop)
        $estratoMap = DB::connection($this->src)
            ->table('predio_estratos')
            ->pluck('estrato', 'id');

        // Process in predio_id order for efficient informacion lookups
        DB::connection($this->src)
            ->table('predio_avaluos')
            ->orderBy('predio_id')
            ->orderBy('vigencia')
            ->chunk($this->batchSize, function ($avaluos) use (&$count, &$skipCount, &$warnCount, $ecoCodeMap, $estratoMap) {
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

                    // Warn about sentinel tasa_por_mil
                    if (isset($avaluo->tasa_por_mil) && $avaluo->tasa_por_mil == -1) {
                        $this->addWarning('predio_avaluos', $avaluo->id,
                            "tasa_por_mil=-1 (sentinel; not yet computed) for predio_id={$avaluo->predio_id} vigencia={$avaluo->vigencia}");
                        $warnCount++;
                    }

                    $propertyUlid = $this->predioIdMap[(string) $avaluo->predio_id] ?? null;
                    if (! $propertyUlid) {
                        $skipCount++;

                        continue;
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
                        // Fall back: use earliest available informacion
                        $info = $predioInfos->where('deleted_at', null)->sortBy('created_at')->first()
                               ?? $predioInfos->sortBy('created_at')->first();

                        if ($info) {
                            $this->addWarning('property_records', "{$avaluo->predio_id}/{$avaluo->vigencia}",
                                "No informacion on/before {$yearEnd}; using earliest available.");
                            $warnCount++;
                        } else {
                            $this->addWarning('property_records', "{$avaluo->predio_id}/{$avaluo->vigencia}",
                                "No informacion at all for predio_id={$avaluo->predio_id}; skipping record.");
                            $skipCount++;

                            continue;
                        }
                    }

                    $stratum = isset($info->predio_estrato_id)
                        ? ($estratoMap[$info->predio_estrato_id] ?? null)
                        : null;

                    // Preserve raw IGAC destination code; economic_destination_id stays null
                    // until a post-migration enrichment step populates the v0.2 mapping.
                    $ecoCode = isset($info->codigo_destino_economico_id)
                        ? ($ecoCodeMap[$info->codigo_destino_economico_id] ?? null)
                        : null;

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
                        'economic_destination_code' => $ecoCode?->codigo ?? null,
                        'economic_destination_id' => null,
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
            $this->addWarning('assessments', $predioId, "No property mapping for predio_id={$predioId}; skipping assessments.");

            return 0;
        }

        foreach ($vigencias as $vigencia) {
            $year = (int) $vigencia['vigencia'];

            $record = DB::table('property_records')
                ->where('property_id', $propertyUlid)
                ->where('fiscal_year', $year)
                ->first();

            if (! $record) {
                $this->addWarning('assessments', "{$predioId}/{$year}", "No property_record for property={$propertyUlid} year={$year}; skipping.");

                continue;
            }

            $statute = DB::table('property_tax_statutes')
                ->where('applies_from_year', '<=', $year)
                ->where(fn ($q) => $q->where('applies_to_year', '>=', $year)->orWhereNull('applies_to_year'))
                ->orderByDesc('applies_from_year')
                ->first();

            if (! $statute) {
                $this->addWarning('assessments', "{$predioId}/{$year}", "No statute for year={$year}; skipping assessment.");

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
                'assessable_type' => $assessableType,
                'assessable_id' => $assessableId,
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
                    $this->addWarning('assessment_details', "{$predioId}/{$year}/{$type}", "No rate_setting for type={$type} year={$year}; skipping detail.");

                    continue;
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

        DB::connection($this->src)
            ->table('estado_cuentas')
            ->orderBy('id')
            ->chunk($this->batchSize, function ($rows) use (&$count) {
                $inserts = [];
                foreach ($rows as $row) {
                    $years = array_keys(json_decode($row->data, true) ?? []);
                    $firstYear = (int) ($years[0] ?? 0);

                    $statute = DB::table('property_tax_statutes')
                        ->where('applies_from_year', '<=', $firstYear)
                        ->where(fn ($q) => $q->where('applies_to_year', '>=', $firstYear)->orWhereNull('applies_to_year'))
                        ->orderByDesc('applies_from_year')
                        ->first();

                    if (! $statute || $statute->administrative_charge === null) {
                        $this->addWarning('property_tax_account_statements', $row->id, "No administrative_charge for statute covering year {$firstYear}");
                    }

                    $validBefore = $row->created_at ?? now();
                    if ($statute !== null) {
                        $interestMonth = (int) ($statute->interest_start_month ?? 1);
                        $validBefore = Carbon::create($firstYear, $interestMonth)->startOfMonth()->subDay()
                            ->addDays((int) ($statute->due_date_offset ?? 0))
                            ->toDateString();
                    }

                    $inserts[] = [
                        'id' => $this->ulid(),
                        'years' => $row->data,
                        'valid_before' => $validBefore,
                        'ip' => $row->ip,
                        'administrative_charge' => $statute?->administrative_charge,
                        'deleted_at' => null, // no deleted_at in v0.1 estado_cuentas
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
                    ];
                    $count++;
                }

                if (! $this->dryRun && count($inserts)) {
                    DB::table('property_tax_account_statements')->insertOrIgnore($inserts);
                }
            });

        $this->recordStat('property_tax_account_statements', $count);
        $this->info("    ✓ {$count} account statements");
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

        // Check 2: All property_records have valid property_type_id
        $missingTypes = DB::table('property_records as pr')
            ->leftJoin('property_types as pt', 'pr.property_type_id', '=', 'pt.id')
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

        // Check 5: properties count
        $srcCount = DB::connection($this->src)->table('predios')->count();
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

    private function resolveFilterType(string $tarifaType): ?string
    {
        // Normalize the polymorphic type
        $type = class_basename($tarifaType);

        return match ($type) {
            'PredioEstrato' => 'stratum_matches',
            'RangoAvaluo' => 'appraisal_in_currency_unit_range',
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
            'appraisal_in_currency_unit_range' => $estratificacion->tarifa_id,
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
            'CE' => 'ce',
            'E' => 'ce',   // IGAC: Cédula de Extranjería
            'TI' => 'ti',
            'T' => 'ti',   // IGAC: Tarjeta de Identidad
            'RC' => 'rc',
            'R' => 'rc',   // IGAC: Registro Civil
            'PA' => 'pp',   // v0.1 alias for Pasaporte
            'PP' => 'pp',
            'P' => 'pp',   // IGAC: Pasaporte
            'PEP' => 'pep',
            'DIE' => 'die',
            'TE' => 'te',
            'NUIP' => 'nuip',
            'U' => 'nuip', // IGAC: NUIP
        ];
        $tipo = strtoupper(trim($tipo ?? ''));
        if (! isset($map[$tipo])) {
            $this->addWarning('predio_propietarios', $rowId,
                "Unknown tipo_documento='{$tipo}'; defaulting to 'cc'.");

            return 'cc';
        }

        return $map[$tipo];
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
                'v1_id' => (string) $id,
                'v2_id' => null,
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
