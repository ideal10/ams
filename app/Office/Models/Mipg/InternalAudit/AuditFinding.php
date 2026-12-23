<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\FindingCriticality;
use App\Office\Enums\Mipg\InternalAudit\FindingStatus;
use App\Office\Models\Mipg\InternalAudit\Concerns\HasDocuments;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What an audit found against its criteria. Its documents are the evidence of
 * who is audited.
 *
 * @property string $id
 * @property string $internal_audit_id
 * @property string|null $internal_audit_test_id
 * @property int $number
 * @property FindingStatus $status
 * @property string $title
 * @property string $criterion
 * @property string $condition
 * @property string $cause
 * @property string $effect
 * @property string $recommendation
 * @property int $probability
 * @property int $impact
 * @property bool $is_materialized
 * @property FindingCriticality $criticality
 * @property string|null $response
 * @property bool|null $is_accepted
 * @property CarbonInterface|null $responded_at
 * @property string $decision_reason
 * @property CarbonInterface|null $decided_at
 * @property-read InternalAudit $audit
 * @property-read AuditTest|null $test
 * @property-read OfficeUser|null $responder
 * @property-read OfficeUser|null $decider
 */
class AuditFinding extends Model
{
    use AuditsChanges, HasDocuments, HasUlids;

    protected $table = 'internal_audit_findings';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'decision_reason' => ''];

    protected function casts(): array
    {
        return [
            'number' => 'integer', 'status' => FindingStatus::class, 'probability' => 'integer', 'impact' => 'integer', 'is_materialized' => 'boolean', 'criticality' => FindingCriticality::class,
            'is_accepted' => 'boolean', 'responded_at' => 'datetime', 'decided_at' => 'datetime',
        ];
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(InternalAudit::class, 'internal_audit_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(AuditTest::class, 'internal_audit_test_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ImprovementAction::class, 'internal_audit_finding_id');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'responded_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'decided_by');
    }
}
