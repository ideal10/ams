<?php

/**
 * Part of the `dfu:` namespace: commands that move Financiero data into AMS.
 *
 * Backfills Financiero (Gen-1) payment-agreement, authorized-invoice,
 * and agreement-payment ("abono") data into AMS's own tables
 * (property_tax_agreements/_installments/_payments, property_tax_authorized_invoices).
 *
 * This is separate from the retired `migrate:dfu` (which migrated the general
 * v0.1→v0.2 property/assessment schema) — it exists because the financiero↔AMS bridge
 * for these three domains was only wired up on 2026-07-15
 * (commit 6fee31ab), and financiero still creates some of these records
 * directly against its own Gen-1 tables without ever calling the bridge
 * (see docs/property-tax-ams-migration-plan.md and the create-flow defect
 * noted in `teso-acuerdosPredialCrear.php`). It backfills whatever exists in
 * Gen-1 today, idempotently, keyed by each Gen-1 `consecutive`-equivalent id
 * (not by date — there is no reliable cutover point to migrate from).
 *
 * USAGE:
 *   php artisan dfu:property-tax-agreements
 *   (the old name, migrate:dfu-property-tax-agreements, still works)
 *     --source-db=<financiero database name>
 *     --tenant=<v0.2 tenant id>
 *     --dry-run
 */

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MigrateDfuPropertyTaxAgreements extends Command
{
    protected $signature = 'dfu:property-tax-agreements
        {--source-db= : Source financiero database name}
        {--source-host=127.0.0.1 : Source database host}
        {--source-port=3306 : Source database port}
        {--source-user= : Source database username}
        {--source-password= : Source database password}
        {--source-driver=mysql : Source database driver (mysql|sqlite)}
        {--dry-run : Validate without writing}
        {--batch-size=500 : Records per batch}
        {--tenant= : Tenant ID — initializes tenancy so writes go to that tenant\'s v0.2 database}
    ';

    protected $description = 'Backfill Financiero (Gen-1) payment-agreement/authorized-invoice/abono data into AMS';

    /**
     * @var list<string>
     */
    protected $aliases = ['migrate:dfu-property-tax-agreements'];

    /** @var string Source DB connection name */
    private string $src = 'dfu_source';

    private bool $dryRun = false;

    private int $batchSize = 500;

    /** @var array<string, string|false> Cache: cadastralCode => property ULID, or false if none found */
    private array $propertyIdCache = [];

    private array $stats = [];

    private array $warnings = [];

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');
        $this->batchSize = (int) $this->option('batch-size');

        $this->info('=== Property Tax Agreements/Authorized-Invoices/Abonos Backfill ===');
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

        $this->configureSourceConnection();
        $this->ensureMigrationLogTable();

        $this->migrateAgreements();
        $this->migrateAuthorizedInvoices();
        $this->migrateAgreementPayments();

        $this->printSummary();

        return self::SUCCESS;
    }

    private function configureSourceConnection(): void
    {
        $driver = $this->option('source-driver') ?? 'mysql';

        if (! $this->option('source-db')) {
            $this->error('--source-db is required.');
            exit(self::FAILURE);
        }

        $config = $driver === 'sqlite'
            ? ['driver' => 'sqlite', 'database' => $this->option('source-db'), 'prefix' => '']
            : [
                'driver' => $driver,
                'host' => $this->option('source-host'),
                'port' => (int) $this->option('source-port'),
                'database' => $this->option('source-db'),
                'username' => $this->option('source-user'),
                'password' => $this->option('source-password') ?? '',
                'charset' => 'utf8',
                'prefix' => '',
            ];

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
        if ($this->dryRun || Schema::hasTable('dfu_migration_log')) {
            return;
        }

        Schema::create('dfu_migration_log', function ($table) {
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
    }

    private function resolvePropertyId(string $cadastralCode): string|false
    {
        if (array_key_exists($cadastralCode, $this->propertyIdCache)) {
            return $this->propertyIdCache[$cadastralCode];
        }

        $propertyId = Property::where('cadastral_code', $cadastralCode)->value('id') ?? false;

        return $this->propertyIdCache[$cadastralCode] = $propertyId;
    }

    private function addWarning(string $entity, mixed $id, string $message): void
    {
        $this->warnings[] = compact('entity', 'id', 'message');
        if ($this->getOutput()->isVerbose()) {
            $this->warn("    ⚠ [{$entity}#{$id}] {$message}");
        }
        if (! $this->dryRun) {
            DB::table('dfu_migration_log')->insert([
                'section' => 'property_tax_agreements_backfill',
                'entity' => $entity,
                'v0_1_id' => (string) $id,
                'v0_2_id' => null,
                'status' => 'warning',
                'message' => $message,
                'created_at' => now(),
            ]);
        }
    }

    private function recordStat(string $key, int $count): void
    {
        $this->stats[$key] = ($this->stats[$key] ?? 0) + $count;
    }

    private function printSummary(): void
    {
        $this->info('');
        $this->info('═══════════════════════════════════════════════════════');
        $this->info('BACKFILL SUMMARY');
        $this->info('═══════════════════════════════════════════════════════');

        foreach ($this->stats as $key => $count) {
            $this->info(sprintf('  %-40s %d', $key, $count));
        }

        $warnCount = count($this->warnings);
        if ($warnCount > 0) {
            $this->warn("⚠  {$warnCount} warnings emitted. Review dfu_migration_log for details.");
        } else {
            $this->info('✓  No warnings.');
        }

        if ($this->dryRun) {
            $this->warn('[DRY RUN] No data was written. Remove --dry-run to execute.');
        }
    }

    // ── Agreements ───────────────────────────────────────────────────────────

    private function migrateAgreements(): void
    {
        $this->info('Migrating agreements (tesoacuerdopredial)...');
        $count = 0;

        DB::connection($this->src)->table('tesoacuerdopredial')
            ->orderBy('idacuerdo')
            ->chunk($this->batchSize, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    if ($this->migrateOneAgreement($row)) {
                        $count++;
                    }
                }
            });

        $this->recordStat('agreements', $count);
    }

    private function migrateOneAgreement(object $row): bool
    {
        $propertyId = $this->resolvePropertyId($row->codcatastral);

        if ($propertyId === false) {
            $this->addWarning('tesoacuerdopredial', $row->idacuerdo, "No property found for cadastral code '{$row->codcatastral}'.");

            return false;
        }

        if ($this->dryRun) {
            return true;
        }

        $detRows = DB::connection($this->src)->table('tesoacuerdopredial_det')
            ->where('idacuerdo', $row->idacuerdo)
            ->get();

        $years = $detRows->pluck('vigencia')->map(fn ($y) => (int) $y)->unique()->sort()->values()->all();
        if ($years === []) {
            $years = [(int) $row->vigencia];
        }

        $annulledAt = null;
        if (($row->estado ?? null) === 'N') {
            $annulledAt = Carbon::now();
            $this->addWarning('tesoacuerdopredial', $row->idacuerdo, 'Agreement is annulled in Gen-1 (estado=N) but Gen-1 has no annulled_at timestamp — using migration time as a best-effort value.');
        }

        $agreement = Agreement::updateOrCreate(
            ['consecutive' => (int) $row->idacuerdo],
            [
                'property_id' => $propertyId,
                'account_statement_id' => null,
                'total_amount' => (float) $row->valor_pago,
                'years' => $years,
                'agreed_at' => LocalDate::startOfDay($row->fecha_acuerdo),
                'annulled_at' => $annulledAt,
            ],
        );

        $pagos = DB::connection($this->src)->table('tesoacuerdopredial_pagos')
            ->where('idacuerdo', $row->idacuerdo)
            ->orderBy('cuota')
            ->get();

        foreach ($pagos as $pago) {
            $agreement->installments()->updateOrCreate(
                ['number' => (int) $pago->cuota],
                [
                    'due_date' => Carbon::parse($pago->fecha_pago),
                    'amount' => (float) $pago->valor_pago,
                ],
            );
        }

        return true;
    }

    // ── Authorized invoices ──────────────────────────────────────────────────

    private function migrateAuthorizedInvoices(): void
    {
        $this->info('Migrating authorized invoices (tesoautorizapredial)...');
        $count = 0;

        DB::connection($this->src)->table('tesoautorizapredial')
            ->orderBy('id_auto')
            ->chunk($this->batchSize, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    if ($this->migrateOneAuthorizedInvoice($row)) {
                        $count++;
                    }
                }
            });

        $this->recordStat('authorized_invoices', $count);
    }

    private function migrateOneAuthorizedInvoice(object $row): bool
    {
        $propertyId = $this->resolvePropertyId($row->codcatastral);

        if ($propertyId === false) {
            $this->addWarning('tesoautorizapredial', $row->id_auto, "No property found for cadastral code '{$row->codcatastral}'.");

            return false;
        }

        if ($this->dryRun) {
            return true;
        }

        // tesoautorizapredial has no per-vigencia detail table (unlike
        // tesoacuerdopredial_det) and no `years`/`vigencia` column of its own
        // — Gen-1 does not record which fiscal year(s) a legacy authorized
        // invoice covers. Rather than guess, this is left empty with a
        // warning (matching this project's "don't fabricate data" convention
        // — see the removed findOrCreateImpliedRateSetting() in gaps.md).
        $this->addWarning('tesoautorizapredial', $row->id_auto, 'Gen-1 has no fiscal-year data for authorized invoices — years left empty.');

        AuthorizedInvoice::updateOrCreate(
            ['consecutive' => (int) $row->id_auto],
            [
                'property_id' => $propertyId,
                'account_statement_id' => null,
                'amount' => (float) $row->valor_pago,
                'years' => [],
                // The last instant of the day, as every due date made here.
                'due_date' => LocalDate::endOfDay($row->fecha_pago),
            ],
        );

        return true;
    }

    // ── Agreement payments (abonos) ──────────────────────────────────────────

    private function migrateAgreementPayments(): void
    {
        $this->info('Migrating agreement payments (tesoabono, tipomovimiento=201)...');
        $count = 0;

        DB::connection($this->src)->table('tesoabono')
            ->where('tipomovimiento', '201')
            ->orderBy('id_abono')
            ->chunk($this->batchSize, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    if ($this->migrateOneAgreementPayment($row)) {
                        $count++;
                    }
                }
            });

        $this->recordStat('agreement_payments', $count);
    }

    private function migrateOneAgreementPayment(object $row): bool
    {
        if ($this->dryRun) {
            $agreement = Agreement::where('consecutive', (int) $row->idacuerdo)->first();

            return $agreement !== null;
        }

        $agreement = Agreement::where('consecutive', (int) $row->idacuerdo)->first();

        if ($agreement === null) {
            $this->addWarning('tesoabono', $row->id_abono, "No migrated agreement found for idacuerdo {$row->idacuerdo}.");

            return false;
        }

        if (AgreementPayment::where('consecutive', (int) $row->id_abono)->exists()) {
            return true;
        }

        // Apply the payment to the agreement's oldest unpaid installments
        // first, up to valortotal — mirrors LiquidacionTrait::insertLiquidacion()'s
        // running-total behavior (the live code's own logic for splitting a
        // payment across installments), reusing AgreementPayment::record()
        // directly rather than reimplementing the split.
        $remaining = (float) $row->valortotal;
        $installmentAmounts = [];

        $unpaidInstallments = $agreement->installments()->whereNull('paid_at')->orderBy('number')->get();

        foreach ($unpaidInstallments as $installment) {
            if ($remaining <= 0) {
                break;
            }

            $amount = min((float) MoneyFactory::toDecimalString($installment->amount), $remaining);
            $installmentAmounts[$installment->id] = $amount;
            $remaining -= $amount;
        }

        if ($installmentAmounts === []) {
            $this->addWarning('tesoabono', $row->id_abono, 'No unpaid installments available to apply this payment to.');

            return false;
        }

        $payment = AgreementPayment::record($agreement, $installmentAmounts, syncToFinanciero: false);
        $payment->forceFill(['consecutive' => (int) $row->id_abono])->save();

        if (($row->estado ?? null) !== 'S') {
            $payment->reverse();
        }

        return true;
    }
}
