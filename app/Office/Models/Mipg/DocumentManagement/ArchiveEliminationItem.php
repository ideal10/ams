<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file of an elimination, with the place it had when it was proposed.
 *
 * @property string $id
 * @property string $archive_elimination_id
 * @property string $archive_file_id
 * @property string $box
 * @property string $folder
 * @property string $excluded_reason
 * @property-read ArchiveElimination $elimination
 * @property-read ArchiveFile $file
 */
class ArchiveEliminationItem extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['excluded_reason' => ''];

    public function elimination(): BelongsTo
    {
        return $this->belongsTo(ArchiveElimination::class, 'archive_elimination_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ArchiveFile::class, 'archive_file_id');
    }
}
