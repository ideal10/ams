<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\Sampling;
use App\Office\Enums\Mipg\InternalAudit\TestKind;
use App\Office\Enums\Mipg\InternalAudit\TestResult;
use App\Office\Models\Mipg\InternalAudit\Concerns\HasDocuments;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A test of the work programme and, once done, its working paper. Who is
 * audited never sees it.
 *
 * @property string $id
 * @property string $internal_audit_id
 * @property string|null $internal_audit_risk_id
 * @property int $number
 * @property TestKind $kind
 * @property string $name
 * @property string $criterion
 * @property string $procedure
 * @property Sampling $sampling
 * @property string $population
 * @property string $sample
 * @property string $sampling_reason
 * @property string $assigned_to
 * @property CarbonInterface|null $due_on
 * @property TestResult $result
 * @property string $sources
 * @property string|null $details
 * @property string|null $conclusion
 * @property string|null $finished_by
 * @property CarbonInterface|null $finished_at
 * @property string|null $reviewed_by
 * @property CarbonInterface|null $reviewed_at
 * @property string $review_note
 * @property-read InternalAudit $audit
 * @property-read AuditRisk|null $risk
 * @property-read OfficeUser $assignee
 * @property-read OfficeUser|null $finisher
 * @property-read OfficeUser|null $reviewer
 */
class AuditTest extends Model
{
    use AuditsChanges, HasDocuments, HasUlids;

    protected $table = 'internal_audit_tests';

    protected $guarded = ['id'];

    protected $attributes = ['result' => 'pending', 'sources' => '', 'review_note' => ''];

    protected function casts(): array
    {
        return [
            'number' => 'integer', 'kind' => TestKind::class, 'sampling' => Sampling::class, 'due_on' => 'date:Y-m-d', 'result' => TestResult::class, 'finished_at' => 'datetime', 'reviewed_at' => 'datetime',
        ];
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(InternalAudit::class, 'internal_audit_id');
    }

    public function risk(): BelongsTo
    {
        return $this->belongsTo(AuditRisk::class, 'internal_audit_risk_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'assigned_to');
    }

    public function finisher(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'finished_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'reviewed_by');
    }
}
