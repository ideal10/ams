<?php

/**
 * ICA Tax Catalog Import
 *
 * Imports financiero's ICA (Industria y Comercio) catalog tables into AMS's
 * `ica_tax_*` tenant tables: economic activities (CIIU codes), the primary
 * commercial/industrial/services tax rate settings, and the sanction catalog.
 *
 * This command is a deliverable, not an operation: writing and testing it is
 * the implementation work. Actually running it against a tenant's legacy data
 * is a separate, manual, post-implementation step — see
 * docs/ica-tax-implementation-plan.md §2.
 *
 * USAGE:
 *   php artisan treasury:import-ica-catalogs
 *     --source-db=<financiero database name>
 *     --source-host=<host>
 *     --source-port=<port>
 *     --source-user=<user>
 *     --source-password=<password>
 *     --tenant=<AMS tenant id>
 *     --dry-run
 *
 * Connects to financiero's MySQL the same way MigrateDFU does: an explicit,
 * runtime-registered connection built from --source-* options, verified with
 * getPdo() before anything else runs. Never Tenant::legacyDatabase() — that
 * mechanism is dead code over columns already dropped from the schema.
 */

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Private\Models\Treasury\ICATax\EconomicActivity;
use App\Private\Models\Treasury\ICATax\RateSetting;
use App\Private\Models\Treasury\ICATax\Sanction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportICACatalogs extends Command
{
    protected $signature = 'treasury:import-ica-catalogs
        {--source-db= : Financiero database name}
        {--source-host=127.0.0.1 : Source database host}
        {--source-port=3306 : Source database port}
        {--source-user= : Source database username}
        {--source-password= : Source database password}
        {--dry-run : Validate without writing}
        {--tenant= : Tenant ID — initializes tenancy before running so all writes go to that tenant\'s database}
    ';

    protected $description = 'Import financiero\'s ICA catalog tables (CIIU activities, rate settings, sanctions) into AMS';

    /** Source DB connection name */
    private string $src = 'ica_catalog_import';

    private bool $dryRun = false;

    /**
     * Maps financiero's `tesoingresos_ica.codigo` to the AMS RateSettingType.
     * Codigo '04' (accounting/GL-mapping concepts such as P11/P13 withholding)
     * is intentionally excluded — that concern is deferred to the accounting
     * voucher phase, not part of the catalog import.
     */
    private const RATE_TYPE_BY_LEGACY_CODE = [
        '01' => 'commercial',
        '02' => 'industrial',
        '03' => 'services',
    ];

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');

        $this->info('=== ICA Tax Catalog Import ===');
        if ($this->dryRun) {
            $this->warn('[DRY RUN] No data will be written.');
        }

        if ($tenantId = $this->option('tenant')) {
            $tenant = Tenant::query()->where('id', $tenantId)->first();
            if (! $tenant) {
                $this->error("✗ Tenant '{$tenantId}' not found.");

                return self::FAILURE;
            }
            tenancy()->initialize($tenant);
            $this->info("✓ Tenancy initialized for tenant: {$tenant->id}");
        }

        if (! $this->configureSourceConnection()) {
            return self::FAILURE;
        }

        $activityCount = $this->importEconomicActivities();
        $rateCount = $this->importRateSettings();
        $sanctionCount = $this->importSanctions();

        $this->info('');
        $this->info('═══════════════════════════════════════════════════════');
        $this->info('IMPORT SUMMARY');
        $this->info(sprintf('  %-30s %d', 'Economic activities', $activityCount));
        $this->info(sprintf('  %-30s %d', 'Rate settings', $rateCount));
        $this->info(sprintf('  %-30s %d', 'Sanctions', $sanctionCount));
        $this->info('═══════════════════════════════════════════════════════');

        return self::SUCCESS;
    }

    private function configureSourceConnection(): bool
    {
        if (! $this->option('source-db')) {
            $this->error('--source-db is required.');

            return false;
        }

        if (! $this->option('source-user')) {
            $this->error('--source-user is required.');

            return false;
        }

        config(['database.connections.'.$this->src => [
            'driver' => 'mysql',
            'host' => $this->option('source-host'),
            'port' => (int) $this->option('source-port'),
            'database' => $this->option('source-db'),
            'username' => $this->option('source-user'),
            'password' => $this->option('source-password') ?? '',
            'charset' => 'utf8',
            'prefix' => '',
        ]]);

        try {
            DB::connection($this->src)->getPdo();
            $this->info("✓ Connected to source DB: {$this->option('source-db')}");

            return true;
        } catch (Throwable $e) {
            $this->error("✗ Cannot connect to source DB: {$e->getMessage()}");

            return false;
        }
    }

    /**
     * `codigosciiu` → `ica_tax_economic_activities`, keyed by (code, version)
     * since financiero keeps every past CIIU version rather than overwriting.
     */
    private function importEconomicActivities(): int
    {
        $this->info('  → Importing economic activities (codigosciiu)...');

        $rows = DB::connection($this->src)->table('codigosciiu')->get();
        $count = 0;

        foreach ($rows as $row) {
            if (! $this->dryRun) {
                EconomicActivity::query()->updateOrCreate(
                    ['code' => $row->codigo, 'version' => $row->version],
                    ['name' => $row->nombre, 'rate' => $row->porcentaje],
                );
            }
            $count++;
        }

        $this->info("    ✓ {$count} economic activities");

        return $count;
    }

    /**
     * `tesoingresos_ica` (header: codigo → tipo/nombre) joined with
     * `tesoingresos_ica_det` (detail: codigo → concepto/porcentaje/vigencia)
     * → `ica_tax_rate_settings`, restricted to the three primary tax-type
     * codes (see RATE_TYPE_BY_LEGACY_CODE).
     */
    private function importRateSettings(): int
    {
        $this->info('  → Importing rate settings (tesoingresos_ica_det)...');

        $rows = DB::connection($this->src)
            ->table('tesoingresos_ica_det')
            ->join('tesoingresos_ica', 'tesoingresos_ica.codigo', '=', 'tesoingresos_ica_det.codigo')
            ->whereIn('tesoingresos_ica.codigo', array_keys(self::RATE_TYPE_BY_LEGACY_CODE))
            ->select('tesoingresos_ica_det.*')
            ->get();

        $count = 0;

        foreach ($rows as $row) {
            $type = self::RATE_TYPE_BY_LEGACY_CODE[$row->codigo];

            if (! $this->dryRun) {
                RateSetting::query()->updateOrCreate(
                    [
                        'type' => $type,
                        'applies_from_year' => $row->vigencia,
                        'legacy_concept_code' => $row->concepto,
                    ],
                    ['value' => $row->porcentaje],
                );
            }
            $count++;
        }

        $this->info("    ✓ {$count} rate settings");

        return $count;
    }

    /** `tesosanciones` → `ica_tax_sanctions`, keyed by the legacy `id_sancion`. */
    private function importSanctions(): int
    {
        $this->info('  → Importing sanctions (tesosanciones)...');

        $rows = DB::connection($this->src)->table('tesosanciones')->get();
        $count = 0;

        foreach ($rows as $row) {
            if (! $this->dryRun) {
                Sanction::query()->updateOrCreate(
                    ['legacy_sanction_id' => $row->id_sancion],
                    [
                        'name' => $row->nombre,
                        'rate' => $row->porcentaje,
                        'is_active' => $row->estado === 'S',
                    ],
                );
            }
            $count++;
        }

        $this->info("    ✓ {$count} sanctions");

        return $count;
    }
}
