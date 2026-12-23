<?php

namespace App\Office\Models\Mipg\InternalAudit;

use App\Models\Concerns\AuditsChanges;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\DocumentManagement\StoredDocument;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A file of the module, in the private disk of the tenant.
 *
 * @property string $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property string $sha256
 * @property string $uploaded_by
 * @property CarbonInterface $created_at
 * @property-read OfficeUser $uploader
 */
class AuditDocument extends Model
{
    use AuditsChanges, HasUlids;

    protected $table = 'internal_audit_documents';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    protected function auditExcludedAttributes(): array
    {
        return ['path', 'uploaded_by'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'uploaded_by');
    }

    public function stored(): StoredDocument
    {
        return new StoredDocument($this->path, $this->original_name, $this->mime_type, $this->size, $this->sha256);
    }
}
