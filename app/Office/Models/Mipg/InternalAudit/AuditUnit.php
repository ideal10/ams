<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\UnitKind;
use App\Office\Models\Mipg\Processes\QualityProcess;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something internal control may audit. Written only by `AuditUnitWriter`.
 * The name and who answers for it are read through `identity()`: those of a
 * process are in the process.
 *
 * @property string $id
 * @property int $number
 * @property UnitKind $kind
 * @property string|null $quality_process_id
 * @property string $name
 * @property int|null $dependency_code
 * @property string $dependency_name
 * @property string $owner_identification
 * @property string $owner_name
 * @property string $legal_basis
 * @property CarbonInterface|null $last_audited_on
 * @property string $notes
 * @property bool $is_active
 * @property-read QualityProcess|null $process
 */
class AuditUnit extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'internal_audit_units';

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['number' => 'integer', 'kind' => UnitKind::class, 'dependency_code' => 'integer', 'last_audited_on' => 'date:Y-m-d', 'is_active' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function process(): BelongsTo
    {
        return $this->belongsTo(QualityProcess::class, 'quality_process_id');
    }

    /**
     * @return array{name: string, dependency_code: int|null, dependency_name: string, owner_identification: string, owner_name: string}
     */
    public function identity(): array
    {
        /** @var array{name: string, dependency_code: int|null, dependency_name: string, owner_identification: string, owner_name: string} $identity */
        $identity = ($this->process ?? $this)->only(['name', 'dependency_code', 'dependency_name', 'owner_identification', 'owner_name']);

        return $identity;
    }

    /** Whether it can be audited: an inactive process takes its unit with it. */
    public function isAuditable(): bool
    {
        return $this->is_active && ($this->process === null || $this->process->is_active);
    }
}
