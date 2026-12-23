<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\ActionKind;
use App\Office\Enums\Mipg\InternalAudit\ActionStatus;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An action of an improvement plan.
 *
 * @property string $id
 * @property string $improvement_plan_id
 * @property string|null $internal_audit_finding_id
 * @property int $number
 * @property string $finding_code
 * @property string $finding_description
 * @property string $risk
 * @property string $cause
 * @property ActionKind $kind
 * @property string $action
 * @property string $goal
 * @property string $indicator
 * @property string $responsible_identification
 * @property string $responsible_name
 * @property CarbonInterface $starts_on
 * @property CarbonInterface $ends_on
 * @property string $long_term_reason
 * @property ActionStatus $status
 * @property CarbonInterface|null $done_on
 * @property string $change_status '', requested, approved or rejected
 * @property CarbonInterface|null $change_ends_on
 * @property string|null $change_action
 * @property string $change_reason
 * @property string $change_record
 * @property CarbonInterface|null $original_ends_on
 * @property int|null $goal_percent
 * @property bool|null $is_recurrent
 * @property int|null $effectiveness
 * @property string|null $verification
 * @property CarbonInterface|null $verified_at
 * @property-read ImprovementPlan $plan
 * @property-read OfficeUser|null $verifier
 * @property-read Collection<int, ActionProgress> $progress
 */
class ImprovementAction extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open', 'change_status' => '', 'change_reason' => '', 'change_record' => ''];

    protected function casts(): array
    {
        return [
            'number' => 'integer', 'kind' => ActionKind::class, 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'status' => ActionStatus::class, 'done_on' => 'date:Y-m-d', 'change_ends_on' => 'date:Y-m-d',
            'original_ends_on' => 'date:Y-m-d', 'goal_percent' => 'integer', 'is_recurrent' => 'boolean', 'effectiveness' => 'integer', 'verified_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ImprovementPlan::class, 'improvement_plan_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'verified_by');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(ActionProgress::class)->orderBy('date')->orderBy('id');
    }
}
