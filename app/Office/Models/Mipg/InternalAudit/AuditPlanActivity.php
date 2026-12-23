<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\ActivityKind;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An activity of the annual plan. Written only by `AuditPlanWriter`.
 *
 * @property string $id
 * @property string $internal_audit_plan_id
 * @property int $number
 * @property ActivityKind $kind
 * @property string|null $internal_audit_unit_id
 * @property string $name
 * @property string $responsible
 * @property CarbonInterface $starts_on
 * @property CarbonInterface $ends_on
 * @property int $auditor_days
 * @property CarbonInterface|null $done_on
 * @property string $result
 * @property string $cancelled_reason
 * @property string $change_reason
 * @property bool $is_change_pending
 * @property string $change_record
 * @property CarbonInterface|null $change_approved_on
 * @property-read AuditPlan $plan
 * @property-read AuditUnit|null $unit
 */
class AuditPlanActivity extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'internal_audit_plan_activities';

    protected $guarded = ['id'];

    protected $attributes = ['cancelled_reason' => '', 'change_reason' => '', 'change_record' => '', 'is_change_pending' => false];

    protected function casts(): array
    {
        return [
            'number' => 'integer', 'kind' => ActivityKind::class, 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'auditor_days' => 'integer', 'done_on' => 'date:Y-m-d',
            'is_change_pending' => 'boolean', 'change_approved_on' => 'date:Y-m-d',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AuditPlan::class, 'internal_audit_plan_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AuditUnit::class, 'internal_audit_unit_id');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_reason !== '';
    }
}
