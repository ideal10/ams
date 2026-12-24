<?php

namespace App\Office\Services\Mipg\Processes;

use App\Exceptions\TranslatableException;
use App\Office\Enums\Mipg\Processes\ProcessClassification;
use App\Office\Exceptions\Mipg\Processes\ProcessWriteBlocked;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Services\Financiero\FinancieroProcesses;
use App\Office\Services\Mipg\OrganizationNames;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of the processes. Each one is saved in Financiero first,
 * whose quality documents read them, and then here; if Financiero does not
 * take it, nothing is saved.
 */
class ProcessWriter
{
    public function __construct(private FinancieroProcesses $financiero, private OrganizationNames $names) {}

    /**
     * Copies the processes of Financiero and becomes their owner, all or
     * none. Repeating it only brings what is missing or different, so it also
     * mends a save whose answer was lost.
     *
     * @param  string  $userDocument  who does it, for the audit of Financiero
     * @param  bool  $handsOver  false only for a dry run, whose caller rolls the copy back
     * @return array{processes: int, orphan_documents: list<array{process: string, documents: int}>}
     *
     * @throws ProcessWriteBlocked
     */
    public function bring(string $userDocument, bool $handsOver = true): array
    {
        $found = $this->financiero->all();

        DB::transaction(function () use ($found, $userDocument, $handsOver): void {
            $known = QualityProcess::query()->lockForUpdate()->get();
            $sent = [];

            foreach ($found['processes'] as $row) {
                $process = $known->firstWhere('id', $row['ams_id']) ?? $known->firstWhere('number', $row['id']) ?? new QualityProcess;

                if (! $process->exists) {
                    $process->id = $row['ams_id'] ?? $process->newUniqueId();
                }

                $process->fill([
                    'number' => $row['id'], 'name' => $row['name'], 'prefix' => $row['prefix'], 'is_active' => $row['is_active'],
                    'classification' => ProcessClassification::tryFrom($row['classification']) ?? throw new ProcessWriteBlocked('unknown_classification', ['process' => $row['name']]),
                ])->save();
                $sent[] = [...$row, 'ams_id' => $process->id];
            }

            // Last, so that a failure here undoes the copy.
            if ($handsOver) {
                $this->financiero->handOver($sent, $userDocument);
            }
        });

        return ['processes' => count($found['processes']), 'orphan_documents' => $found['orphan_documents']];
    }

    /**
     * Creates a process, or changes the one given.
     *
     * @param  array{name: string, classification: string, prefix: string, is_active: bool, dependency_code: int|null, owner_identification: string}  $data
     *
     * @throws TranslatableException
     */
    public function save(?QualityProcess $process, array $data, string $userDocument): QualityProcess
    {
        return DB::transaction(function () use ($process, $data, $userDocument): QualityProcess {
            $process = $process === null ? new QualityProcess : QualityProcess::query()->lockForUpdate()->findOrFail($process->id);

            if (! $process->exists) {
                $process->id = $process->newUniqueId();
            }

            $process->fill([
                'name' => trim((string) preg_replace('/\s+/u', ' ', $data['name'])), 'classification' => $data['classification'], 'prefix' => mb_strtoupper(trim($data['prefix'])), 'is_active' => $data['is_active'],
                ...$this->names->resolve($data['dependency_code'], $data['owner_identification'], $process->exists ? $process->only(['dependency_code', 'dependency_name', 'owner_identification', 'owner_name']) : null),
            ]);

            // Who answers for it is only kept here.
            if (! $process->exists || $process->isDirty(['name', 'classification', 'prefix', 'is_active'])) {
                $process->number = $this->financiero->save([
                    'ams_id' => $process->id, 'name' => $process->name, 'classification' => $process->classification->value, 'prefix' => $process->prefix, 'is_active' => $process->is_active,
                ], $userDocument);
            }

            $process->save();

            return $process;
        });
    }
}
