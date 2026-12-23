<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\DocumentManagement\AccessLevel;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveEliminationStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveTransferStatus;
use App\Office\Enums\Mipg\DocumentManagement\FinalDisposition;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A file (expediente) of the archive. Who sees it, and who changes it, is
 * decided by `ArchiveAccess`; it is written only by `ArchiveFileWriter` and
 * by the processes it goes through.
 *
 * @property string $id
 * @property int $year
 * @property int $sequence
 * @property string $number
 * @property string $retention_series_id
 * @property string $series_code
 * @property string $series_name
 * @property int $dependency_code
 * @property string $dependency_name
 * @property string $subject
 * @property string $party_identification
 * @property string $party_name
 * @property ArchiveSupport $support
 * @property AccessLevel $access_level
 * @property string $access_reason
 * @property string|null $location_id
 * @property string $folder
 * @property string $notes
 * @property CarbonInterface $opened_on
 * @property CarbonInterface|null $closed_on
 * @property ArchiveFileStatus $status
 * @property ArchiveStage $stage
 * @property int|null $management_years
 * @property int|null $central_years
 * @property FinalDisposition|null $disposition
 * @property CarbonInterface|null $management_until
 * @property CarbonInterface|null $central_until
 * @property string $index_hash
 * @property string $created_by
 * @property int $revision
 * @property-read RetentionSeries $series
 * @property-read Collection<int, ArchiveDocument> $documents
 * @property-read Collection<int, ArchiveFileGrant> $grants
 * @property-read OfficeUser $creator
 */
class ArchiveFile extends Model
{
    use AuditsChanges, HasFactory, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open', 'stage' => 'management', 'revision' => 1];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'sequence' => 'integer',
            'dependency_code' => 'integer',
            'support' => ArchiveSupport::class,
            'access_level' => AccessLevel::class,
            'opened_on' => 'date:Y-m-d',
            'closed_on' => 'date:Y-m-d',
            'status' => ArchiveFileStatus::class,
            'stage' => ArchiveStage::class,
            'management_years' => 'integer',
            'central_years' => 'integer',
            'disposition' => FinalDisposition::class,
            'management_until' => 'date:Y-m-d',
            'central_until' => 'date:Y-m-d',
            'revision' => 'integer',
        ];
    }

    /** The place is audited by its path, which the writers add. */
    protected function auditExcludedAttributes(): array
    {
        return ['year', 'sequence', 'retention_series_id', 'dependency_code', 'location_id', 'created_by', 'revision'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(RetentionSeries::class, 'retention_series_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ArchiveDocument::class)->orderBy('position');
    }

    public function grants(): HasMany
    {
        return $this->hasMany(ArchiveFileGrant::class)->orderBy('created_at');
    }

    public function loans(): HasMany
    {
        return $this->hasMany(ArchiveLoan::class);
    }

    public function transferItems(): HasMany
    {
        return $this->hasMany(ArchiveTransferItem::class);
    }

    public function eliminationItems(): HasMany
    {
        return $this->hasMany(ArchiveEliminationItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return $this->status === ArchiveFileStatus::Open;
    }

    public function hasPaper(): bool
    {
        return $this->support !== ArchiveSupport::Electronic;
    }

    public static function numberOf(int $year, int $sequence): string
    {
        return sprintf('%d-%05d', $year, $sequence);
    }

    /**
     * Adds what its documents, but the withdrawn ones, add up to:
     * `documents_count`, `folios`, `electronic_count`, `size`, `first_date`
     * and `last_date`.
     */
    #[Scope]
    protected function withTotals(Builder $query): void
    {
        $kept = fn (Builder $documents): Builder => $documents->where('withdrawn_reason', '');

        $query->withCount(['documents' => $kept, 'documents as electronic_count' => fn (Builder $documents): Builder => $kept($documents)->where('support', ArchiveSupport::Electronic)])
            ->withSum(['documents as folios' => $kept], 'folios')
            ->withSum(['documents as size' => $kept], 'size')
            ->withMin(['documents as first_date' => $kept], 'date')
            ->withMax(['documents as last_date' => $kept], 'date');
    }

    #[Scope]
    protected function existing(Builder $query): void
    {
        $query->where('status', '!=', ArchiveFileStatus::Eliminated);
    }

    /** The ones that are in no process that would move or end them. */
    #[Scope]
    protected function idle(Builder $query): void
    {
        $query->whereDoesntHave('transferItems.transfer', fn (Builder $transfer): Builder => $transfer->where('status', ArchiveTransferStatus::Sent))
            ->whereDoesntHave('eliminationItems', fn (Builder $items): Builder => $items->where('excluded_reason', '')
                ->whereHas('elimination', fn (Builder $elimination): Builder => $elimination->whereIn('status', ArchiveEliminationStatus::ACTIVE)));
    }
}
