<?php

namespace App\Office\Models\Mipg\InternalAudit;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How critical a unit was found for the plan of a year. Audited in the plan.
 *
 * @property string $id
 * @property string $internal_audit_unit_id
 * @property string $unit_name
 * @property string $legal_basis
 * @property CarbonInterface|null $last_audited_on
 * @property array<string, int> $scores criterion key => 1 to 5
 * @property string|null $criticality
 * @property-read AuditUnit $unit
 */
class AuditPlanRating extends Model
{
    use HasUlids;

    protected $table = 'internal_audit_plan_ratings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'last_audited_on' => 'date:Y-m-d', 'criticality' => 'decimal:2'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(AuditUnit::class, 'internal_audit_unit_id');
    }
}
