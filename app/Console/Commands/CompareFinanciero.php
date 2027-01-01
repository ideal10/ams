<?php

namespace App\Console\Commands;

use App\Console\Concerns\WalksTenants;
use App\Models\Tenant;
use App\Office\Jobs\Treasury\CompareWithFinanciero;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroComparison;
use App\Office\Services\Treasury\Financiero\Comparison\FoundDifference;
use Illuminate\Console\Command;

/**
 * Compares what AMS and Financiero hold of the same documents. It only prints
 * what differs, unless it is asked to repair: then it writes it down and sends
 * again the copies of invoices that are wrong. What changes the books is never
 * repaired from here; staff approve it.
 *
 * Run after restoring either application from a backup, before issuing or
 * collecting anything.
 */
class CompareFinanciero extends Command
{
    use WalksTenants;

    protected $signature = 'financiero:compare
        {--tenant= : Only compare the given tenant ID (defaults to all active tenants)}
        {--from= : Leave out the documents from before this day (Y-m-d)}
        {--repair : Write down the differences and send again the wrong copies of invoices}
        {--queue : Leave it to the worker, as every night}';

    protected $description = 'Compare the invoices, bookings and cash receipts of AMS and Financiero';

    public function handle(FinancieroComparison $comparison): int
    {
        $from = $this->option('from');

        if (validator(['from' => $from], ['from' => 'nullable|date_format:Y-m-d'])->fails()) {
            $this->error('--from must be a day, like 2026-12-31.');

            return self::INVALID;
        }

        return $this->walkTenants(function (Tenant $tenant) use ($comparison, $from): void {
            if ($this->option('queue')) {
                CompareWithFinanciero::dispatch($tenant->id);

                return;
            }

            if ($this->option('repair')) {
                $found = array_sum(array_map(fn (string $part): int => $comparison->record($part, $from), FinancieroComparison::PARTS));
                $this->info("{$tenant->id}: {$found} differences, written down.");

                return;
            }

            $differences = collect($comparison->find($from));
            $this->info("{$tenant->id}: {$differences->count()} differences.");

            if ($differences->isNotEmpty()) {
                $this->table(['Difference', 'Document', 'Number', 'AMS', 'Financiero'], $differences->map(fn (FoundDifference $difference): array => [
                    $difference->kind->value,
                    $difference->documentType,
                    $difference->documentNumber,
                    $this->summary($difference->ams),
                    $this->summary($difference->financiero),
                ]));
            }
        });
    }

    /**
     * @param  array<string, mixed>|null  $side
     */
    private function summary(?array $side): string
    {
        return $side === null ? '—' : json_encode(array_filter($side, fn (mixed $value): bool => $value !== null), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
