<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file of a transfer, and what the archive that received it answered.
 *
 * @property string $id
 * @property string $archive_transfer_id
 * @property string $archive_file_id
 * @property bool|null $is_accepted
 * @property string $reason
 * @property string|null $location_id
 * @property string $folder
 * @property-read ArchiveTransfer $transfer
 * @property-read ArchiveFile $file
 */
class ArchiveTransferItem extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_accepted' => 'boolean'];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(ArchiveTransfer::class, 'archive_transfer_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ArchiveFile::class, 'archive_file_id');
    }
}
