<?php

/**
 * ICA Tax Catalog Import
 *
 * Imports financiero's ICA (Industria y Comercio) catalog tables into AMS's
 * `ica_tax_*` tenant tables: economic activities (CIIU codes), tax concepts
 * (the primary commercial/industrial/services rates plus the avisos y
 * tableros / bomberil surcharge rates), and the sanction catalog.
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
use App\Private\Models\Treasury\ICATax\Concept;
use App\Private\Models\Treasury\ICATax\EconomicActivity;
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

    protected $description = 'Import financiero\'s ICA catalog tables (CIIU activities, concepts, sanctions) into AMS';

    /** Source DB connection name */
    private string $src = 'ica_catalog_import';

    private bool $dryRun = false;

    /**
     * Maps financiero's `tesoingresos_ica.codigo` to the AMS ConceptType for
     * the three primary tax-type rates.
     */
    private const CONCEPT_TYPE_BY_LEGACY_CODE = [
        '01' => 'commercial',
        '02' => 'industrial',
        '03' => 'services',
    ];

    /**
     * `tesoingresos_ica_det` rows under codigo '04' ("OTROS CONCEPTOS") are a
     * mixed bucket: sub-codes '05'/'06' are the avisos y tableros / sobretasa
     * bomberil surcharge rates every declaration needs (see
     * teso-industria.php's automatic-mode branch), while other `concepto`
     * values under the same codigo (e.g. 'P11', 'P13') are accounting/GL
     * account-mapping rows for the voucher/reflejar phase, not tax rates —
     * those are intentionally excluded here since they're not in
     * CONCEPT_TYPE_BY_LEGACY_CODE's `codigo` set and aren't in this map.
     */
    private const SURCHARGE_TYPE_BY_LEGACY_SUB_CODE = [
        '05' => 'billboard',
        '06' => 'fire_department',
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
        $conceptCount = $this->importConcepts();
        $sanctionCount = $this->importSanctions();

        $this->info('');
        $this->info('═══════════════════════════════════════════════════════');
        $this->info('IMPORT SUMMARY');
        $this->info(sprintf('  %-30s %d', 'Economic activities', $activityCount));
        $this->info(sprintf('  %-30s %d', 'Concepts', $conceptCount));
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
     * → `ica_tax_concepts`: the three primary tax-type rates (see
     * CONCEPT_TYPE_BY_LEGACY_CODE) plus the avisos/bomberil surcharge rates
     * nested under codigo '04' (see SURCHARGE_TYPE_BY_LEGACY_SUB_CODE).
     */
    private function importConcepts(): int
    {
        $this->info('  → Importing concepts (tesoingresos_ica_det)...');

        $count = $this->importPrimaryConcepts() + $this->importSurchargeConcepts();

        $this->info("    ✓ {$count} concepts");

        return $count;
    }

    private function importPrimaryConcepts(): int
    {
        $rows = DB::connection($this->src)
            ->table('tesoingresos_ica_det')
            ->join('tesoingresos_ica', 'tesoingresos_ica.codigo', '=', 'tesoingresos_ica_det.codigo')
            ->whereIn('tesoingresos_ica.codigo', array_keys(self::CONCEPT_TYPE_BY_LEGACY_CODE))
            ->select('tesoingresos_ica_det.*')
            ->get();

        $count = 0;

        foreach ($rows as $row) {
            $type = self::CONCEPT_TYPE_BY_LEGACY_CODE[$row->codigo];

            if (! $this->dryRun) {
                Concept::query()->updateOrCreate(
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

        return $count;
    }

    private function importSurchargeConcepts(): int
    {
        $rows = DB::connection($this->src)
            ->table('tesoingresos_ica_det')
            ->where('codigo', '04')
            ->whereIn('concepto', array_keys(self::SURCHARGE_TYPE_BY_LEGACY_SUB_CODE))
            ->get();

        $count = 0;

        foreach ($rows as $row) {
            $type = self::SURCHARGE_TYPE_BY_LEGACY_SUB_CODE[$row->concepto];

            if (! $this->dryRun) {
                Concept::query()->updateOrCreate(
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
