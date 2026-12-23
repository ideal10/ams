<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\ImprovementPlanStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementSource;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a unit will do about findings. Its steps are written by
 * `ImprovementPlanWriter`.
 *
 * @property string $id
 * @property int $year
 * @property int $sequence
 * @property string $number
 * @property ImprovementPlanStatus $status
 * @property ImprovementSource $source
 * @property string|null $internal_audit_id
 * @property string $source_reference
 * @property string $unit_name
 * @property string $responsible_identification
 * @property string $responsible_name
 * @property string $delegate_identification
 * @property string $delegate_name
 * @property CarbonInterface $formulated_on
 * @property string $return_reason
 * @property string|null $opinion
 * @property CarbonInterface|null $opinion_at
 * @property string $approval_record
 * @property CarbonInterface|null $approved_on
 * @property-read InternalAudit|null $audit
 * @property-read OfficeUser|null $opinionAuthor
 * @property-read Collection<int, ImprovementAction> $actions
 */
class ImprovementPlan extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'source_reference' => '', 'delegate_identification' => '', 'delegate_name' => '', 'return_reason' => '', 'approval_record' => ''];

    protected function casts(): array
    {
        return [
            'year' => 'integer', 'sequence' => 'integer', 'status' => ImprovementPlanStatus::class, 'source' => ImprovementSource::class, 'formulated_on' => 'date:Y-m-d', 'opinion_at' => 'datetime', 'approved_on' => 'date:Y-m-d',
        ];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['year', 'sequence', 'internal_audit_id', 'opinion_by', 'created_by'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(InternalAudit::class, 'internal_audit_id');
    }

    public function opinionAuthor(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'opinion_by');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ImprovementAction::class)->orderBy('number');
    }
}
