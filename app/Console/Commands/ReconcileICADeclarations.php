<?php

/**
 * ICA Declaration Import Reconciliation
 *
 * Per fiscal year, compares financiero's legacy `tesoindustria` declarations
 * against AMS's imported `ica_tax_declarations`: row counts and the sum of
 * each side's grand-total column. Required before any cutover — see
 * docs/ica-tax-implementation-plan.md §2 Phase 3.
 *
 * This is a read-only report: it never writes to either database. Like
 * treasury:import-ica-declarations, actually running it against a tenant's
 * data (and reviewing its output) is a manual, post-implementation
 * operational step — writing and testing the report is the implementation
 * deliverable.
 *
 * USAGE:
 *   php artisan treasury:reconcile-ica-declarations
 *     --source-db=<financiero database name>
 *     --source-host=<host>
 *     --source-port=<port>
 *     --source-user=<user>
 *     --source-password=<password>
 *     --tenant=<AMS tenant id>
 *     --from-year=<lower bound, defaults to legacy MIN(ageliquidado)>
 *     --to-year=<upper bound, defaults to legacy MAX(ageliquidado)>
 */

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Private\Models\Treasury\ICATax\Declaration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReconcileICADeclarations extends Command
{
    protected $signature = 'treasury:reconcile-ica-declarations
        {--source-db= : Financiero database name}
        {--source-host=127.0.0.1 : Source database host}
        {--source-port=3306 : Source database port}
        {--source-user= : Source database username}
        {--source-password= : Source database password}
        {--from-year= : Lower fiscal year bound (defaults to legacy MIN(ageliquidado))}
        {--to-year= : Upper fiscal year bound (defaults to legacy MAX(ageliquidado))}
        {--tenant= : Tenant ID — initializes tenancy so AMS-side reads come from that tenant\'s database}
    ';

    protected $description = 'Reconcile AMS\'s imported ICA declarations against financiero\'s legacy tesoindustria*, per fiscal year';

    private string $src = 'ica_reconcile';

    private bool $mismatchFound = false;

    public function handle(): int
    {
        $this->info('=== ICA Declaration Import Reconciliation ===');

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

        $years = $this->resolveYears();

        if ($years->isEmpty()) {
            $this->warn('No fiscal years found to reconcile.');

            return self::SUCCESS;
        }

        $rows = $years->map(fn (int $year) => $this->reconcileYear($year));

        $this->table(
            ['Fiscal Year', 'Legacy Count', 'AMS Count', 'Δ Count', 'Legacy Σ Total', 'AMS Σ Total', 'Δ Σ Total'],
            $rows->all(),
        );

        if ($this->mismatchFound) {
            $this->warn('⚠ Mismatches found — review before cutover.');
        } else {
            $this->info('✓ All reconciled years match.');
        }

        return $this->mismatchFound ? self::FAILURE : self::SUCCESS;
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

    /** @return \Illuminate\Support\Collection<int, int> */
    private function resolveYears(): \Illuminate\Support\Collection
    {
        $from = $this->option('from-year');
        $to = $this->option('to-year');

        if (! $from || ! $to) {
            $bounds = DB::connection($this->src)->table('tesoindustria')
                ->selectRaw('MIN(ageliquidado) as min_year, MAX(ageliquidado) as max_year')
                ->first();

            $from ??= $bounds?->min_year;
            $to ??= $bounds?->max_year;
        }

        if (! $from || ! $to) {
            return collect();
        }

        return collect(range((int) $from, (int) $to));
    }

    /** @return array{0: int, 1: int, 2: int, 3: int, 4: string, 5: string, 6: string} */
    private function reconcileYear(int $year): array
    {
        // 'N' = anulada (voided); AMS imports voided declarations as
        // soft-deleted, so Declaration::inYear() already excludes them the
        // same way this legacy-side filter does.
        $legacy = DB::connection($this->src)->table('tesoindustria')
            ->where('ageliquidado', $year)
            ->where('estado', '!=', 'N');

        $legacyCount = (clone $legacy)->count();
        $legacySum = (float) (clone $legacy)->sum('valortotal');

        $amsCount = Declaration::query()->inYear($year)->count();
        $amsSum = (float) Declaration::query()->inYear($year)->sum('total');

        $countDelta = $amsCount - $legacyCount;
        $sumDelta = round($amsSum - $legacySum, 2);

        if ($countDelta !== 0 || abs($sumDelta) > 0.01) {
            $this->mismatchFound = true;
        }

        return [
            $year,
            $legacyCount,
            $amsCount,
            $countDelta,
            number_format($legacySum, 2),
            number_format($amsSum, 2),
            number_format($sumDelta, 2),
        ];
    }
}
