<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What somebody said about a published inventory, and what was answered.
 *
 * @property string $id
 * @property string $archive_elimination_id
 * @property CarbonInterface $date
 * @property string $person
 * @property string $text
 * @property string $answer
 * @property string $registered_by
 * @property-read ArchiveElimination $elimination
 */
class ArchiveEliminationObservation extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['answer' => ''];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function elimination(): BelongsTo
    {
        return $this->belongsTo(ArchiveElimination::class, 'archive_elimination_id');
    }
}
