<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Services\Treasury\DocumentAmountsFreezer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Freezes in whole pesos, per fiscal year, the property tax documents that
 * were issued before they kept those amounts and can still be paid (see
 * `DocumentAmountsFreezer`). Run once at the go-live, after a `--dry-run`
 * whose list was reviewed: the documents it leaves alone must be annulled and
 * issued again, since Financiero is not told to collect them. Safe to repeat.
 */
class FreezeDocumentAmounts extends Command
{
    protected $signature = 'treasury:freeze-document-amounts
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}
        {--dry-run : List what would be frozen and what would be left alone, and change nothing}';

    protected $description = 'Freeze in whole pesos the unpaid property tax documents issued before they kept their amounts per year';

    public function handle(DocumentAmountsFreezer $freezer): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $failed = 0;

        foreach ($tenants as $tenant) {
            try {
                tenancy()->initialize($tenant);

                $this->freezeTenant($freezer, $tenant);
            } catch (Throwable $e) {
                $failed++;

                Log::error("Freezing the document amounts failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function freezeTenant(DocumentAmountsFreezer $freezer, Tenant $tenant): void
    {
        $dryRun = (bool) $this->option('dry-run');
        $frozen = [];
        $leftAlone = [];

        activity()->withoutLogging(function () use ($freezer, $dryRun, &$frozen, &$leftAlone): void {
            foreach (DocumentAmountsFreezer::DOCUMENTS as $model) {
                $type = (new $model)->getMorphClass();
                $frozen[$type] = 0;

                foreach ($freezer->open($model)->lazyById() as $document) {
                    try {
                        $frozen[$type] += (int) $freezer->freeze($document, $dryRun);
                    } catch (PropertyTaxCalculationException $e) {
                        $leftAlone[] = ['type' => $type, 'consecutive' => (int) $document->consecutive, 'reason' => $e->getMessage()];
                    }
                }
            }
        });

        foreach ($frozen as $type => $count) {
            $this->info("{$tenant->id}: {$count} {$type} ".($dryRun ? 'would be frozen' : 'frozen'));
        }

        if ($leftAlone !== []) {
            $this->warn("{$tenant->id}: ".count($leftAlone).' left alone, to be annulled and issued again:');
            $this->table(['Document', 'Number', 'Reason'], $leftAlone);
        }

        if (! $dryRun && (array_sum($frozen) > 0 || $leftAlone !== [])) {
            activity('treasury')
                ->event('frozen')
                ->withProperties([
                    'source' => 'system',
                    'frozen' => $frozen,
                    'left_alone_count' => count($leftAlone),
                    'left_alone' => array_map(fn (array $document): string => "{$document['type']} {$document['consecutive']}", $leftAlone),
                ])
                ->log('Property tax document amounts frozen in whole pesos');
        }
    }
}
