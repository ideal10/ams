<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Models\Mipg\InternalAudit\Concerns\HasDocuments;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An audit of the annual plan. Its steps are written by `InternalAuditWriter`.
 *
 * @property string $id
 * @property int $year
 * @property int $sequence
 * @property string $number
 * @property string $internal_audit_plan_activity_id
 * @property string $internal_audit_unit_id
 * @property AuditStatus $status
 * @property string $title
 * @property string $unit_name
 * @property string $dependency_name
 * @property string $auditee_identification
 * @property string $auditee_name
 * @property string $delegate_identification
 * @property string $delegate_name
 * @property string|null $objective
 * @property string|null $scope
 * @property string|null $criteria
 * @property string|null $understanding
 * @property CarbonInterface|null $period_from
 * @property CarbonInterface|null $period_until
 * @property CarbonInterface $starts_on
 * @property CarbonInterface $ends_on
 * @property CarbonInterface|null $opening_on
 * @property int $control_threshold
 * @property CarbonInterface|null $commitment_signed_at
 * @property CarbonInterface|null $representation_signed_at
 * @property string|null $scope_limitation
 * @property CarbonInterface|null $programme_approved_at
 * @property CarbonInterface|null $preliminary_on
 * @property CarbonInterface|null $answers_until
 * @property string $annulment_reason
 * @property-read AuditPlanActivity $activity
 * @property-read AuditUnit $unit
 * @property-read Collection<int, AuditMember> $members
 * @property-read Collection<int, AuditRisk> $risks
 * @property-read Collection<int, AuditTest> $tests
 * @property-read Collection<int, InformationRequest> $requests
 * @property-read Collection<int, AuditFinding> $findings
 * @property-read ImprovementPlan|null $improvementPlan
 * @property-read Collection<int, AuditReport> $reports
 * @property-read OfficeUser|null $commitmentSigner
 * @property-read OfficeUser|null $representationSigner
 * @property-read OfficeUser|null $programmeApprover
 */
class InternalAudit extends Model
{
    use AuditsChanges, HasDocuments, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'planning'];

    protected function casts(): array
    {
        return [
            'year' => 'integer', 'sequence' => 'integer', 'status' => AuditStatus::class, 'period_from' => 'date:Y-m-d', 'period_until' => 'date:Y-m-d', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d',
            'opening_on' => 'date:Y-m-d', 'control_threshold' => 'integer', 'commitment_signed_at' => 'datetime', 'representation_signed_at' => 'datetime', 'programme_approved_at' => 'datetime', 'preliminary_on' => 'date:Y-m-d', 'answers_until' => 'date:Y-m-d',
        ];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['year', 'sequence', 'internal_audit_plan_activity_id', 'internal_audit_unit_id', 'commitment_signed_by', 'representation_signed_by', 'programme_approved_by', 'created_by'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(AuditPlanActivity::class, 'internal_audit_plan_activity_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AuditUnit::class, 'internal_audit_unit_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(AuditMember::class)->orderByDesc('is_lead')->orderBy('id');
    }

    public function risks(): HasMany
    {
        return $this->hasMany(AuditRisk::class)->orderBy('number');
    }

    public function tests(): HasMany
    {
        return $this->hasMany(AuditTest::class)->orderBy('number');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(InformationRequest::class)->orderBy('number');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(AuditFinding::class)->orderBy('number');
    }

    public function improvementPlan(): HasOne
    {
        return $this->hasOne(ImprovementPlan::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(AuditReport::class)->orderBy('version');
    }

    public function commitmentSigner(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'commitment_signed_by');
    }

    public function representationSigner(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'representation_signed_by');
    }

    public function programmeApprover(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'programme_approved_by');
    }
}
