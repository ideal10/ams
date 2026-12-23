<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A version of the report of an audit, printed executive and detailed.
 *
 * @property string $id
 * @property string $internal_audit_id
 * @property int $version
 * @property string|null $strengths
 * @property string $result a `ReportResult`, or '' while it is not chosen
 * @property string|null $conclusion
 * @property string|null $benefit
 * @property array<string, string>|null $summaries
 * @property string $without_plan_reason
 * @property string $recipients
 * @property string $correction_reason
 * @property array<string, mixed>|null $snapshot
 * @property CarbonInterface|null $issued_at
 * @property-read InternalAudit $audit
 * @property-read OfficeUser|null $issuer
 */
class AuditReport extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'internal_audit_reports';

    protected $guarded = ['id'];

    protected $attributes = ['result' => '', 'without_plan_reason' => '', 'recipients' => '', 'correction_reason' => ''];

    protected function casts(): array
    {
        return ['version' => 'integer', 'summaries' => 'array', 'snapshot' => 'array', 'issued_at' => 'datetime'];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['snapshot', 'issued_by', 'created_by'];
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(InternalAudit::class, 'internal_audit_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'issued_by');
    }
}
