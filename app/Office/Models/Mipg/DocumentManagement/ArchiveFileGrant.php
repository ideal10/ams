<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use App\Office\Models\OfficeUser;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An employee who may read a file of another dependency, or a reserved one.
 *
 * @property string $id
 * @property string $archive_file_id
 * @property string $identification_number
 * @property string $name
 * @property string $granted_by
 * @property-read OfficeUser $granter
 */
class ArchiveFileGrant extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(ArchiveFile::class, 'archive_file_id');
    }

    public function granter(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'granted_by');
    }
}
