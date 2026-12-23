<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\InternalAudit\RequestStatus;
use App\Office\Models\Mipg\InternalAudit\Concerns\HasDocuments;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an audit asks who is audited for.
 *
 * @property string $id
 * @property string $internal_audit_id
 * @property int $number
 * @property string $description
 * @property CarbonInterface $due_on
 * @property RequestStatus $status
 * @property string|null $answer
 * @property string|null $answered_by
 * @property CarbonInterface|null $answered_at
 * @property string $return_reason
 * @property-read OfficeUser $requester
 * @property-read OfficeUser|null $answerer
 */
class InformationRequest extends Model
{
    use AuditsChanges, HasDocuments, HasUlids;

    protected $table = 'internal_audit_requests';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open', 'return_reason' => ''];

    protected function casts(): array
    {
        return ['number' => 'integer', 'due_on' => 'date:Y-m-d', 'status' => RequestStatus::class, 'answered_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'requested_by');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'answered_by');
    }
}
