<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Exceptions\TranslatableException;
use App\Office\Enums\Mipg\InternalAudit\UnitKind;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Services\Mipg\OrganizationNames;
use Illuminate\Support\Facades\DB;

/**
 * Writes the audit universe. Only the head of internal control does it.
 */
class AuditUnitWriter
{
    public function __construct(private InternalAuditAccess $access, private OrganizationNames $names) {}

    /**
     * Adds the active processes that are not in the universe yet.
     *
     * @return int how many were added
     *
     * @throws InternalAuditException
     */
    public function addProcesses(): int
    {
        $this->access->assertDirects();

        return DB::transaction(function (): int {
            $next = $this->nextNumber();
            $missing = QualityProcess::query()->where('is_active', true)->whereNotIn('id', AuditUnit::query()->whereNotNull('quality_process_id')->select('quality_process_id'))->orderBy('number')->get()
                ->filter(fn (QualityProcess $process): bool => $process->classification->isAuditable())->values();

            foreach ($missing as $index => $process) {
                AuditUnit::create(['number' => $next + $index, 'kind' => UnitKind::Process, 'quality_process_id' => $process->id]);
            }

            return $missing->count();
        });
    }

    /**
     * Creates a unit that is not a process, or changes the one given. Of the
     * unit of a process only what the process does not say changes.
     *
     * @param  array{kind: string, name: string, dependency_code: int|null, owner_identification: string, legal_basis: string, last_audited_on: string|null, notes: string, is_active: bool}  $data
     *
     * @throws TranslatableException
     */
    public function save(?AuditUnit $unit, array $data): AuditUnit
    {
        $this->access->assertDirects();

        return DB::transaction(function () use ($unit, $data): AuditUnit {
            $unit = $unit === null ? new AuditUnit(['number' => $this->nextNumber()]) : AuditUnit::query()->lockForUpdate()->findOrFail($unit->id);

            $unit->fill(['legal_basis' => $data['legal_basis'], 'last_audited_on' => $data['last_audited_on'], 'notes' => $data['notes'], 'is_active' => $data['is_active']]);

            if ($unit->quality_process_id === null) {
                if ($data['kind'] === UnitKind::Process->value) {
                    throw new InternalAuditException('unit.process_by_hand');
                }

                if (trim($data['name']) === '') {
                    throw new InternalAuditException('unit.without_name');
                }

                $unit->fill([
                    'kind' => $data['kind'], 'name' => trim($data['name']),
                    ...$this->names->resolve($data['dependency_code'], $data['owner_identification'], $unit->exists ? $unit->only(['dependency_code', 'dependency_name', 'owner_identification', 'owner_name']) : null),
                ]);
            }

            $unit->save();

            return $unit;
        });
    }

    private function nextNumber(): int
    {
        return (int) AuditUnit::query()->lockForUpdate()->max('number') + 1;
    }
}
