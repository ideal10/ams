<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveEliminationStatus;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Files on their way to be eliminated, or already eliminated. Written only by
 * `ArchiveEliminationWriter`.
 *
 * @property string $id
 * @property int $year
 * @property int $sequence
 * @property string $number
 * @property string $reason
 * @property ArchiveEliminationStatus $status
 * @property CarbonInterface|null $published_from
 * @property CarbonInterface|null $published_until
 * @property string $published_at_place
 * @property string $record_number
 * @property CarbonInterface|null $record_date
 * @property string $method
 * @property string $annulment_reason
 * @property string $proposed_by
 * @property string|null $finished_by
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $created_at
 * @property-read Collection<int, ArchiveEliminationItem> $items
 * @property-read Collection<int, ArchiveEliminationObservation> $observations
 * @property-read OfficeUser $proposer
 * @property-read OfficeUser|null $finisher
 */
class ArchiveElimination extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'proposed'];

    protected function casts(): array
    {
        return [
            'year' => 'integer', 'sequence' => 'integer', 'status' => ArchiveEliminationStatus::class, 'published_from' => 'date:Y-m-d', 'published_until' => 'date:Y-m-d',
            'record_date' => 'date:Y-m-d', 'finished_at' => 'datetime',
        ];
    }

    /** Its files and observations are audited in it, by the writer. */
    protected function auditExcludedAttributes(): array
    {
        return ['year', 'sequence', 'proposed_by', 'finished_by', 'finished_at'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function items(): HasMany
    {
        return $this->hasMany(ArchiveEliminationItem::class);
    }

    public function observations(): HasMany
    {
        return $this->hasMany(ArchiveEliminationObservation::class)->orderBy('id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'proposed_by');
    }

    public function finisher(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'finished_by');
    }
}
