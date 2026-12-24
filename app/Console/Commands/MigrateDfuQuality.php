<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Models\Tenant;
use App\Office\Services\Mipg\Processes\ProcessWriter;
use App\Office\Services\Mipg\QualityDocuments\QualityDocumentImporter;
use App\Office\Services\Mipg\QualityDocuments\QualityImportVerifier;
use App\Office\Services\Treasury\IcaTax\Import\IcaImportReport;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Part of the `dfu:` namespace: moves Financiero's processes and quality
 * documents, with their files, into AMS (docs/quality-documents.md). It
 * works as `dfu:ica-tax` does, with two differences:
 *
 * - It reads through Financiero's `api/`, not its database: the files come
 *   along, and the tenant already has its address and token.
 * - Bringing the processes also hands them over: Financiero notes their AMS
 *   ids, and its old process screens open the ones of AMS. Nothing else is
 *   written there.
 *
 * It can run again: it adds what is missing, by the code of each document,
 * and goes on with the files where it stopped. `--dry-run` rolls everything
 * back, hands nothing over and copies no files. `--verify` compares
 * Financiero and AMS and fails on any difference. Findings for staff go to
 * `dfu_migration_log` under one run id and, with `--report`, to a JSON file.
 *
 * Exit codes: 0 clean, 2 finished with findings to review, 1 failed or
 * verification differences.
 *
 * USAGE:
 *   php artisan dfu:quality --tenant=<id> [--dry-run] [--only=processes] [--user=<identification>]
 *   php artisan dfu:quality --all --verify
 */
class MigrateDfuQuality extends Command
{
    public const int EXIT_WARNINGS = 2;

    private const array SECTIONS = ['processes', 'documents', 'files'];

    protected $signature = 'dfu:quality
        {--tenant=* : Tenant ids; the current tenant when none is given}
        {--all : Every tenant with the internal-audit or quality-documents flag on}
        {--only=* : Sections to run (processes, documents, files)}
        {--dry-run : Run everything and roll it back}
        {--verify : Compare Financiero and AMS after the run}
        {--report= : Write the report as JSON to this path}
        {--user= : Identification number of who runs it, for the audit of Financiero}';

    protected $description = 'Import Financiero processes and quality documents into AMS';

    public function handle(): int
    {
        $unknown = array_diff($this->option('only'), self::SECTIONS);

        if ($unknown !== []) {
            $this->error('Unknown sections: '.implode(', ', $unknown));

            return self::FAILURE;
        }

        $tenants = $this->tenants();

        if ($tenants === null) {
            return self::FAILURE;
        }

        $lock = Cache::lock('dfu-quality', 6 * 3600);

        if (! $lock->get()) {
            $this->error('Another dfu:quality run is in progress; wait for it to finish.');

            return self::FAILURE;
        }

        try {
            $codes = [];
            $reports = [];

            foreach ($tenants as $tenant) {
                [$codes[], $reports[$tenant->getTenantKey()]] = $tenant->run(fn (): array => $this->importTenant($tenant));
            }

            if ($this->option('report')) {
                file_put_contents($this->option('report'), json_encode($reports, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                $this->info("Report written to {$this->option('report')}.");
            }

            return match (true) {
                in_array(self::FAILURE, $codes, true) => self::FAILURE,
                in_array(self::EXIT_WARNINGS, $codes, true) => self::EXIT_WARNINGS,
                default => self::SUCCESS,
            };
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function importTenant(Tenant $tenant): array
    {
        $this->info("=== dfu:quality — {$tenant->getTenantKey()} ===");
        $hasDocuments = TenantFeature::QualityDocuments->active($tenant);
        $sections = $this->option('only') ?: ($hasDocuments ? self::SECTIONS : ['processes']);

        if (! $hasDocuments && (! TenantFeature::InternalAudit->active($tenant) || $sections !== ['processes'])) {
            $this->error('The quality-documents flag must be on, or internal-audit to import only the processes.');

            return [self::FAILURE, ['error' => 'flags off']];
        }

        $report = new IcaImportReport;
        $runId = (string) Str::ulid();
        $isDryRun = (bool) $this->option('dry-run');

        // Only a dry run is one transaction: each section already keeps all or
        // nothing, and the handover cannot be undone from here.
        if ($isDryRun) {
            DB::beginTransaction();
        }

        try {
            $this->import($sections, $report, $isDryRun);

            if ($this->option('verify')) {
                app(QualityImportVerifier::class)->verify($sections, $report, $isDryRun);
            }
        } catch (Throwable $exception) {
            $this->error("Import failed: {$exception->getMessage()}");
            $this->log($runId, $isDryRun, 'run', 'exception', null, $exception->getMessage(), 'failed');

            return [self::FAILURE, ['error' => $exception->getMessage(), ...$report->toArray()]];
        } finally {
            if ($isDryRun) {
                DB::rollBack();
            }
        }

        foreach ($report->warnings as $warning) {
            $this->log($runId, $isDryRun, $warning['section'], $warning['entity'], $warning['legacy_id'], $warning['message'], 'warning');
        }

        foreach ($report->differences as $difference) {
            $this->log($runId, $isDryRun, 'verify', $difference['check'], $difference['key'], "Financiero {$difference['financiero']}, AMS {$difference['ams']}", 'failed');
        }

        $this->summary($report, $runId, $isDryRun);

        return [
            match (true) {
                $report->hasDifferences() => self::FAILURE,
                $report->warnings !== [] => self::EXIT_WARNINGS,
                default => self::SUCCESS,
            },
            [...$report->toArray(), 'run_id' => $runId],
        ];
    }

    /**
     * @param  list<string>  $sections
     */
    private function import(array $sections, IcaImportReport $report, bool $isDryRun): void
    {
        $importer = app(QualityDocumentImporter::class);

        if (in_array('processes', $sections, true)) {
            $brought = app(ProcessWriter::class)->bring((string) $this->option('user'), handsOver: ! $isDryRun);
            $report->count('processes', 'found', $brought['processes']);

            foreach ($brought['orphan_documents'] as $orphan) {
                $report->warn('processes', 'process', $orphan['process'], "No longer exists in Financiero and has {$orphan['documents']} quality documents");
            }
        }

        if (in_array('documents', $sections, true)) {
            $report->count('documents', 'added', $importer->bring()['added']);
        }

        if (in_array('files', $sections, true)) {
            $pending = $importer->pendingFiles();
            $report->count('files', $isDryRun ? 'to copy' : 'pending', $pending);

            for ($left = $isDryRun ? 0 : $pending; $left > 0; $left = $importer->files()) {
                $this->line("  Files to copy: {$left}");
            }
        }

        if ($sections !== ['processes']) {
            $importer->review($report);
        }
    }

    /**
     * @return list<Tenant>|null null when the tenants cannot be resolved
     */
    private function tenants(): ?array
    {
        if ($this->option('all')) {
            return Tenant::query()->get()->filter(fn (Tenant $tenant): bool => TenantFeature::InternalAudit->active($tenant) || TenantFeature::QualityDocuments->active($tenant))->values()->all();
        }

        if ($this->option('tenant') === []) {
            if (tenant() === null) {
                $this->error('Give --tenant or --all.');

                return null;
            }

            return [tenant()];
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

    /**
     * The table every `dfu:` command shares, as they create it.
     */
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

    private function log(string $runId, bool $isDryRun, string $section, string $entity, ?string $legacyId, string $message, string $status): void
    {
        if ($isDryRun) {
            return;
        }

        $this->ensureMigrationLogTable();
        DB::table('dfu_migration_log')->insert([
            'section' => 'quality.'.$section, 'entity' => $entity, 'v0_1_id' => $legacyId, 'v0_2_id' => null, 'status' => $status, 'message' => $message, 'run_id' => $runId, 'created_at' => now(),
        ]);
    }

    private function summary(IcaImportReport $report, string $runId, bool $isDryRun): void
    {
        foreach ($report->counts as $section => $counts) {
            $this->line(sprintf('  %-10s %s', $section, collect($counts)->map(fn (int $count, string $key) => "{$key}: {$count}")->implode(', ')));
        }

        if ($report->warnings !== []) {
            $this->warn(count($report->warnings).' findings to review'.($isDryRun ? ' (dry run: not logged).' : ": SELECT section, entity, v0_1_id, message FROM dfu_migration_log WHERE run_id = '{$runId}';"));
        }

        if ($report->verified !== []) {
            $report->hasDifferences()
                ? $this->error(count($report->differences).' of '.count($report->verified).' verification checks differ.')
                : $this->info('All '.count($report->verified).' verification checks match.');
        }

        if ($isDryRun) {
            $this->warn('[DRY RUN] Everything was rolled back.');
        }
    }
}
