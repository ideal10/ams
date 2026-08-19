<?php

/**
 * ICA Historical Declaration Import
 *
 * Imports financiero's historical ICA (Industria y Comercio) declarations —
 * `tesoindustria` (header + financial roll-up in `tesoindustria_det`),
 * `tesoindustria_gra` (taxable base), `tesoindustria_ciiu` (per-activity
 * detail), `tesoindustria_san` (sanction lines) — into AMS's `ica_tax_*`
 * tenant tables.
 *
 * This command is a deliverable, not an operation: writing and testing it is
 * the implementation work. Actually running it against a tenant's legacy data
 * is a separate, manual, post-implementation step — see
 * docs/ica-tax-implementation-plan.md §2 Phase 2.
 *
 * Every financial value on the legacy declaration (industria, avisos,
 * bomberil, discounts, interest, totals...) is already computed and stored by
 * financiero at declaration time — this command carries those values through
 * unchanged rather than recomputing them via ICATaxCalculationService, since
 * the source of truth for historical data is what financiero actually
 * charged, not what today's calculator would produce for the same inputs.
 *
 * USAGE:
 *   php artisan treasury:import-ica-declarations
 *     --source-db=<financiero database name>
 *     --source-host=<host>
 *     --source-port=<port>
 *     --source-user=<user>
 *     --source-password=<password>
 *     --tenant=<AMS tenant id>
 *     --from-year=<año liquidar lower bound>
 *     --to-year=<año liquidar upper bound>
 *     --batch-size=500
 *     --dry-run
 *
 * Connects to financiero's MySQL the same way MigrateDFU/ImportICACatalogs do
 * — an explicit, runtime-registered connection built from --source-*
 * options, verified with getPdo() before anything else runs. Never
 * Tenant::legacyDatabase() — that mechanism is dead code over columns
 * already dropped from the schema.
 *
 * Idempotent by `legacy_declaration_id` (financiero's `tesoindustria.id_industria`):
 * a declaration already imported (including soft-deleted ones) is skipped on
 * re-run. Every attempt — success or failure — is recorded in
 * `ica_declaration_import_log`, mirroring `dfu_migration_log`.
 */

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Private\Enums\Treasury\ICATax\DeclarationCalculationMode;
use App\Private\Models\Treasury\ICATax\Declaration;
use App\Private\Models\Treasury\ICATax\DeclarationActivityDetail;
use App\Private\Models\Treasury\ICATax\DeclarationSanction;
use App\Private\Models\Treasury\ICATax\DeclarationTaxableBase;
use App\Private\Models\Treasury\ICATax\EconomicActivity;
use App\Private\Models\Treasury\ICATax\Sanction;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ImportICADeclarations extends Command
{
    protected $signature = 'treasury:import-ica-declarations
        {--source-db= : Financiero database name}
        {--source-host=127.0.0.1 : Source database host}
        {--source-port=3306 : Source database port}
        {--source-user= : Source database username}
        {--source-password= : Source database password}
        {--dry-run : Validate without writing}
        {--from-year= : Only import declarations with año liquidar (ageliquidado) >= this year}
        {--to-year= : Only import declarations with año liquidar (ageliquidado) <= this year}
        {--batch-size=500 : Records fetched per chunk}
        {--tenant= : Tenant ID — initializes tenancy before running so all writes go to that tenant\'s database}
    ';

    protected $description = 'Import financiero\'s historical ICA declarations (tesoindustria*) into AMS';

    /** Source DB connection name */
    private string $src = 'ica_declaration_import';

    private bool $dryRun = false;

    private int $batchSize = 500;

    /** @var array<string, int|false> CIIU code => EconomicActivity id, or false if not found */
    private array $economicActivityIdCache = [];

    /** @var array<string, int|false> legacy id_sancion => Sanction id, or false if not found */
    private array $sanctionIdCache = [];

    private int $importedCount = 0;

    private int $skippedCount = 0;

    private int $errorCount = 0;

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');
        $this->batchSize = (int) $this->option('batch-size');

        $this->info('=== ICA Historical Declaration Import ===');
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

        if (! $this->dryRun) {
            $this->ensureImportLogTable();
        }

        $this->importDeclarations();

        $this->info('');
        $this->info('═══════════════════════════════════════════════════════');
        $this->info('IMPORT SUMMARY');
        $this->info(sprintf('  %-20s %d', 'Imported', $this->importedCount));
        $this->info(sprintf('  %-20s %d', 'Skipped (existing)', $this->skippedCount));
        $this->info(sprintf('  %-20s %d', 'Errors', $this->errorCount));
        $this->info('═══════════════════════════════════════════════════════');

        return $this->errorCount > 0 ? self::FAILURE : self::SUCCESS;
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

    private function ensureImportLogTable(): void
    {
        if (Schema::hasTable('ica_declaration_import_log')) {
            return;
        }

        Schema::create('ica_declaration_import_log', function (Blueprint $table) {
            $table->id();
            $table->string('legacy_id');
            $table->string('target_id')->nullable();
            $table->string('status')->default('ok');
            $table->text('message')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('legacy_id');
            $table->index('status');
        });

        $this->info('✓ Created ica_declaration_import_log table.');
    }

    private function importDeclarations(): void
    {
        $this->info('  → Importing declarations (tesoindustria)...');

        $query = DB::connection($this->src)->table('tesoindustria')->orderBy('id_industria');

        if ($fromYear = $this->option('from-year')) {
            $query->where('ageliquidado', '>=', $fromYear);
        }
        if ($toYear = $this->option('to-year')) {
            $query->where('ageliquidado', '<=', $toYear);
        }

        $query->chunkById($this->batchSize, function ($rows) {
            foreach ($rows as $row) {
                $this->importDeclaration($row);
            }
        }, 'id_industria');
    }

    private function importDeclaration(object $header): void
    {
        $legacyId = (string) $header->id_industria;

        if (Declaration::withTrashed()->where('legacy_declaration_id', $legacyId)->exists()) {
            $this->skippedCount++;

            return;
        }

        if ($this->dryRun) {
            $this->importedCount++;

            return;
        }

        try {
            $declarationId = null;

            DB::transaction(function () use ($header, $legacyId, &$declarationId) {
                $declaration = $this->createDeclaration($header, $legacyId);
                $declarationId = $declaration->id;

                $this->importTaxableBase($declaration, $legacyId);
                $this->importActivityDetails($declaration, $legacyId);
                $this->importSanctions($declaration, $legacyId);

                // 'N' = anulada (voided) in legacy — see teso-buscaindustria.php's
                // `UPDATE tesoindustria SET estado = 'N'`. 'S'/'P' (saved/paid)
                // both import as active; AMS has no local paid/pending status on
                // Declaration — that's PaymentReconciliationService's concern
                // (Phase 5), not this import.
                if ($header->estado === 'N') {
                    $declaration->delete();
                }
            });

            $this->logImport($legacyId, 'ok', $declarationId);
            $this->importedCount++;
        } catch (Throwable $e) {
            $this->logImport($legacyId, 'error', null, $e->getMessage());
            $this->errorCount++;
            $this->warn("  ✗ Declaration {$legacyId}: {$e->getMessage()}");
        }
    }

    /**
     * Header fields come from `tesoindustria`; every financial value comes
     * from its 1:1 `tesoindustria_det` row (joined by id_industria). See the
     * class docblock for the full formulario_idNN → column mapping, grounded
     * against teso-industria.php's INSERT statements and its id36/id37
     * assignment (`id36 = id36a + id36b + id36c`, confirming formulario_id36
     * is the aggregate discount value, not a fourth component).
     */
    private function createDeclaration(object $header, string $legacyId): Declaration
    {
        $det = DB::connection($this->src)->table('tesoindustria_det')->where('id_industria', $legacyId)->first();

        return Declaration::create([
            'fiscal_year' => $header->ageliquidado,
            'taxpayer_identification_number' => $header->tercero,
            'calculation_mode' => ((string) $header->tipcalculo) === '2'
                ? DeclarationCalculationMode::MANUAL
                : DeclarationCalculationMode::AUTOMATIC,
            'industria_tax_value' => $det?->industria,
            'billboard_tax_value' => $det?->avisos,
            'additional_financial_units_value' => $det?->formulario_id22,
            'fire_department_surcharge_value' => $det?->bomberil,
            'security_surcharge_value' => $det?->formulario_id24,
            'total_tax_due' => $det?->formulario_id25,
            'exemption_value' => $det?->formulario_id26,
            'withholdings_value' => $det?->retenciones,
            'self_withholdings_value' => $det?->formulario_id28,
            'prior_year_advance_value' => $det?->antivigant,
            'next_year_advance_value' => $det?->antivigact,
            'sanctions_value' => $det?->sanciones,
            'prior_favor_balance_value' => $det?->formulario_id32,
            // valortotal on tesoindustria_det is formulario_id33/id35 (they're
            // always equal in legacy — id35 is just id33's display mirror), and
            // AMS's amount_to_pay/total_balance_due are likewise always equal in
            // ICATaxCalculationService's DeclarationCalculator — so both AMS
            // columns take the same legacy value here.
            'total_balance_due' => $det?->valortotal,
            // saldofavor is stored negative in legacy (assigned straight from
            // $sumtotal, which is <0 in the favor-balance branch — see
            // teso-industria.php:934-936), but AMS's DeclarationCalculator
            // always stores total_favor_balance as a positive magnitude
            // (sumTotal->absolute()). Flip the sign so imported and
            // live-calculated declarations agree.
            'total_favor_balance' => $det?->saldofavor !== null ? abs((float) $det->saldofavor) : null,
            'amount_to_pay' => $det?->valortotal,
            'discount_percentage' => $det?->vadescuento,
            'prompt_payment_discount_value' => $det?->formulario_id36,
            'interest_percentage' => $det?->formulario_id37p,
            'late_payment_interest_value' => $det?->formulario_id37,
            'total_payable' => $det?->formulario_id38,
            'voluntary_payment_value' => $det?->formulario_id39,
            'total' => $det?->totalpagar,
            // Not recoverable from legacy data without recomputation — see the
            // class docblock on why this import never recomputes. Defaults to
            // false (unknown) rather than guessing.
            'minimum_wage_floor_applied' => false,
            'legacy_declaration_id' => $legacyId,
        ]);
    }

    private function importTaxableBase(Declaration $declaration, string $legacyId): void
    {
        $gra = DB::connection($this->src)->table('tesoindustria_gra')->where('id_industria', $legacyId)->first();

        if (! $gra) {
            return;
        }

        DeclarationTaxableBase::create([
            'gross_income' => $gra->formulario_id08,
            'income_outside_municipality' => $gra->formulario_id09,
            'income_in_municipality' => $gra->formulario_id10,
            'returns_rebates_discounts' => $gra->formulario_id11,
            'export_income' => $gra->formulario_id12,
            'fixed_asset_sales_income' => $gra->formulario_id13,
            'excluded_income' => $gra->formulario_id14,
            'exempt_income' => $gra->formulario_id15,
            'taxable_base' => $gra->formulario_id16,
            // formulario_id17 (sum of the ciiu activity values) is intentionally
            // not carried over — it's redundant with SUM(activity_details.value),
            // which importActivityDetails() below already reconstructs per-row.
            'installed_capacity_kw' => $gra->formulario_id18,
            'energy_law_56_tax_value' => $gra->formulario_id19,
            'declaration_id' => $declaration->id,
        ]);
    }

    private function importActivityDetails(Declaration $declaration, string $legacyId): void
    {
        $rows = DB::connection($this->src)->table('tesoindustria_ciiu')->where('id_industria', $legacyId)->get();

        foreach ($rows as $row) {
            DeclarationActivityDetail::create([
                'income' => $row->ingreso,
                'rate' => $row->tarifa,
                'value' => $row->valor,
                'economic_activity_id' => $this->resolveEconomicActivityId((string) $row->codigociiu),
                'declaration_id' => $declaration->id,
            ]);
        }
    }

    private function importSanctions(Declaration $declaration, string $legacyId): void
    {
        $rows = DB::connection($this->src)->table('tesoindustria_san')->where('id_industria', $legacyId)->get();

        foreach ($rows as $row) {
            DeclarationSanction::create([
                'value' => $row->ddesvalores,
                'sanction_id' => $this->resolveSanctionId((string) $row->ddescuentos),
                'declaration_id' => $declaration->id,
            ]);
        }
    }

    /**
     * `tesoindustria_ciiu` doesn't record which `codigosciiu.version` was in
     * effect at declaration time — only the CIIU `codigo`. Resolve to the
     * highest-version EconomicActivity carrying that code as a best-effort
     * match; leave null (rather than fail the whole declaration) if the code
     * was never imported by treasury:import-ica-catalogs.
     */
    private function resolveEconomicActivityId(string $code): ?int
    {
        if (! array_key_exists($code, $this->economicActivityIdCache)) {
            $id = EconomicActivity::query()->where('code', $code)->orderByDesc('version')->value('id');
            $this->economicActivityIdCache[$code] = $id ?? false;
        }

        $id = $this->economicActivityIdCache[$code];

        return $id === false ? null : $id;
    }

    private function resolveSanctionId(string $legacySanctionId): ?int
    {
        if (! array_key_exists($legacySanctionId, $this->sanctionIdCache)) {
            $id = Sanction::query()->where('legacy_sanction_id', $legacySanctionId)->value('id');
            $this->sanctionIdCache[$legacySanctionId] = $id ?? false;
        }

        $id = $this->sanctionIdCache[$legacySanctionId];

        return $id === false ? null : $id;
    }

    private function logImport(string $legacyId, string $status, ?string $targetId = null, ?string $message = null): void
    {
        DB::table('ica_declaration_import_log')->insert([
            'legacy_id' => $legacyId,
            'target_id' => $targetId,
            'status' => $status,
            'message' => $message,
            'created_at' => now(),
        ]);
    }
}
