<?php

namespace App\Console\Commands;

use App\Console\Concerns\WalksTenants;
use App\Models\Tenant;
use App\Office\Services\Treasury\Financiero\Comparison\PastDataReport;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Lists what went wrong between AMS and Financiero in the past, for staff to
 * decide what is repaired. Changes nothing in either.
 */
class ReportFinancieroPastData extends Command
{
    use WalksTenants;

    protected $signature = 'financiero:past-data-report
        {--tenant= : Only report on the given tenant ID (defaults to all active tenants)}
        {--from= : Leave out the documents from before this day (Y-m-d)}
        {--out= : Write the documents to this new CSV file, and print only how many there are}';

    protected $description = 'Report the invoices, bookings and receipts that AMS and Financiero do not agree on';

    public function handle(PastDataReport $report): int
    {
        $from = $this->option('from');
        $path = $this->option('out');

        if (validator(['from' => $from], ['from' => 'nullable|date_format:Y-m-d'])->fails()) {
            $this->error('--from must be a day, like 2026-12-31.');

            return self::INVALID;
        }

        // 'x' never writes over a file that is there.
        $file = $path === null ? null : @fopen($path, 'x');

        if ($file === false) {
            $this->error("{$path} cannot be created, or is already there.");

            return self::INVALID;
        }

        if ($file !== null) {
            fputcsv($file, ['entidad', 'grupo', 'diferencia', 'tipo', 'documento'], escape: '');
        }

        try {
            return $this->walkTenants(fn (Tenant $tenant) => $this->report($tenant, collect($report->rows($from)), $file));
        } finally {
            if ($file !== null) {
                fclose($file);
            }
        }
    }

    /**
     * @param  Collection<int, array{section: string, kind: string, document_type: string, document: string}>  $rows
     * @param  resource|null  $file
     */
    private function report(Tenant $tenant, Collection $rows, $file): void
    {
        $sections = $rows->groupBy('section');

        $this->info("{$tenant->id}: {$rows->count()}");
        $this->table(['Grupo', 'Documentos'], array_map(fn (string $section): array => [$section, $sections->get($section)?->count() ?? 0], PastDataReport::SECTIONS));

        if ($file === null) {
            foreach ($sections as $section => $documents) {
                $this->line("<options=bold>{$section}</>");
                $documents->groupBy(fn (array $row): string => "{$row['kind']} ({$row['document_type']})")
                    ->each(fn (Collection $group, string $name) => $this->line("  {$name}: {$group->pluck('document')->implode(', ')}"));
            }

            return;
        }

        foreach ($rows as $row) {
            if (fputcsv($file, [$tenant->id, $row['section'], $row['kind'], $row['document_type'], $row['document']], escape: '') === false) {
                throw new RuntimeException('The file could not be written.');
            }
        }
    }
}
