<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An auditor of the team of an audit, and what they declared of their
 * conflicts of interest.
 *
 * @property string $id
 * @property string $internal_audit_id
 * @property string $office_user_id
 * @property bool $is_lead
 * @property CarbonInterface|null $declared_at
 * @property string $conflict
 * @property-read OfficeUser $user
 */
class AuditMember extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'internal_audit_members';

    protected $guarded = ['id'];

    protected $attributes = ['conflict' => ''];

    protected function casts(): array
    {
        return ['is_lead' => 'boolean', 'declared_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'office_user_id');
    }
}
