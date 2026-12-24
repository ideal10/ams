<?php

namespace App\Office\Services\Mipg\QualityDocuments;

use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Models\Mipg\QualityDocuments\QualityDocument;
use App\Office\Services\Financiero\FinancieroProcesses;
use App\Office\Services\Financiero\FinancieroQualityDocuments;
use App\Office\Services\Treasury\IcaTax\Import\IcaImportReport;

/**
 * Compares what Financiero has with what AMS got, for `dfu:quality --verify`.
 * The data of a document is not compared: it may have been corrected here.
 */
class QualityImportVerifier
{
    public function __construct(private FinancieroProcesses $processes, private FinancieroQualityDocuments $documents) {}

    /**
     * @param  list<string>  $sections
     */
    public function verify(array $sections, IcaImportReport $report, bool $isDryRun): void
    {
        if (in_array('processes', $sections, true)) {
            $this->verifyProcesses($report);
        }

        if ($sections !== ['processes']) {
            // A dry run copies no files.
            $this->verifyDocuments($report, ! $isDryRun && in_array('files', $sections, true));
        }
    }

    /**
     * Both sides save every change of a process, so they must be equal.
     */
    private function verifyProcesses(IcaImportReport $report): void
    {
        $here = QualityProcess::query()->get()->keyBy('number');

        foreach ($this->processes->all()['processes'] as $row) {
            $process = $here->get($row['id']);
            $report->compare('processes', (string) $row['id'], self::text($row['prefix'], $row['name'], $row['classification'], $row['is_active']),
                $process === null ? 'missing' : self::text($process->prefix, $process->name, $process->classification->value, $process->is_active));
        }
    }

    private function verifyDocuments(IcaImportReport $report, bool $withFiles): void
    {
        $here = QualityDocument::query()->with('versions')->get()->keyBy('code');

        foreach ($this->documents->all()['documents'] as $row) {
            $document = $here->get($row['code']);
            $report->compare('documents', $row['code'], 'present', $document === null ? 'missing' : 'present');

            if ($withFiles && $row['file'] !== null && $document !== null) {
                $report->compare('files', $row['code'], 'present', $document->versions->last()?->path === null ? 'missing' : 'present');
            }
        }
    }

    private static function text(string $prefix, string $name, string $classification, bool $isActive): string
    {
        return implode(' | ', [$prefix, $name, $classification, $isActive ? 'active' : 'inactive']);
    }
}
