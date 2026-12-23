<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\Processes\ProcessClassification;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Models\Mipg\Processes\QualityProcess;

/**
 * The audit universe, read whole: an entity has some dozens of units.
 */
class AuditUnitCatalog
{
    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return AuditUnit::query()->with('process')->orderBy('number')->get()->map(self::row(...))->all();
    }

    /**
     * How many active processes are not in the universe.
     */
    public function missingProcesses(): int
    {
        return QualityProcess::query()->where('is_active', true)
            ->whereIn('classification', array_filter(ProcessClassification::cases(), fn (ProcessClassification $class): bool => $class->isAuditable()))
            ->whereNotIn('id', AuditUnit::query()->whereNotNull('quality_process_id')->select('quality_process_id'))->count();
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(AuditUnit $unit): array
    {
        return [
            ...$unit->only(['id', 'number', 'legal_basis', 'notes', 'is_active']),
            ...$unit->identity(),
            'kind' => $unit->kind->value,
            'kind_label' => $unit->kind->label(),
            'process_class' => $unit->process?->classification->label() ?? '',
            'last_audited_on' => $unit->last_audited_on?->toDateString(),
            'is_auditable' => $unit->isAuditable(),
        ];
    }
}
