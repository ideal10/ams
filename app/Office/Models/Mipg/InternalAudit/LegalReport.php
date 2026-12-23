<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Models\Mipg\InternalAudit\Concerns\HasDocuments;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A report of the law in the calendar of a year.
 *
 * @property string $id
 * @property string $legal_report_kind_id
 * @property int $year
 * @property string $period
 * @property CarbonInterface|null $due_on
 * @property CarbonInterface|null $done_on
 * @property string $url
 * @property string $notes
 * @property string $not_applicable_reason
 * @property-read LegalReportKind $kind
 * @property-read OfficeUser|null $deliverer
 */
class LegalReport extends Model
{
    use AuditsChanges, HasDocuments, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['url' => '', 'notes' => '', 'not_applicable_reason' => ''];

    protected function casts(): array
    {
        return ['year' => 'integer', 'due_on' => 'date:Y-m-d', 'done_on' => 'date:Y-m-d'];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['delivered_by'];
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(LegalReportKind::class, 'legal_report_kind_id');
    }

    public function deliverer(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'delivered_by');
    }
}
