<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\PlanStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The audit plan of a year. Written only by `AuditPlanWriter`.
 *
 * @property string $id
 * @property int $year
 * @property PlanStatus $status
 * @property string $objective
 * @property string $scope
 * @property list<array{key: string, name: string, weight: int}> $criteria
 * @property int $auditors
 * @property int $business_days
 * @property array<string, int> $deductions
 * @property string $deficit_note
 * @property string $approval_record
 * @property CarbonInterface|null $approved_on
 * @property-read Collection<int, AuditPlanRating> $ratings
 * @property-read Collection<int, AuditPlanActivity> $activities
 */
class AuditPlan extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'internal_audit_plans';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'auditors' => 1];

    protected function casts(): array
    {
        return [
            'year' => 'integer', 'status' => PlanStatus::class, 'criteria' => 'array', 'auditors' => 'integer', 'business_days' => 'integer', 'deductions' => 'array', 'approved_on' => 'date:Y-m-d',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'year';
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(AuditPlanRating::class, 'internal_audit_plan_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(AuditPlanActivity::class, 'internal_audit_plan_id')->orderBy('starts_on')->orderBy('number');
    }

    public function isApproved(): bool
    {
        return $this->status === PlanStatus::Approved;
    }
}
