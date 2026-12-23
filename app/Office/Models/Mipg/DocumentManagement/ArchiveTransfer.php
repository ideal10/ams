<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveTransferStatus;
use App\Office\Enums\Mipg\DocumentManagement\TransferKind;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Files of a dependency on their way to the next archive, or received there.
 * Written only by `ArchiveTransferWriter`.
 *
 * @property string $id
 * @property int $year
 * @property int $sequence
 * @property string $number
 * @property TransferKind $kind
 * @property int $dependency_code
 * @property string $dependency_name
 * @property ArchiveTransferStatus $status
 * @property string $notes
 * @property string $sent_by
 * @property string|null $finished_by
 * @property CarbonInterface|null $finished_at
 * @property string $finishing_note
 * @property CarbonInterface|null $created_at
 * @property-read Collection<int, ArchiveTransferItem> $items
 * @property-read OfficeUser $sender
 * @property-read OfficeUser|null $finisher
 */
class ArchiveTransfer extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'sent'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'sequence' => 'integer', 'kind' => TransferKind::class, 'dependency_code' => 'integer', 'status' => ArchiveTransferStatus::class, 'finished_at' => 'datetime'];
    }

    /** Its files are audited by their number, which the writer adds. */
    protected function auditExcludedAttributes(): array
    {
        return ['year', 'sequence', 'dependency_code', 'sent_by', 'finished_by', 'finished_at'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function items(): HasMany
    {
        return $this->hasMany(ArchiveTransferItem::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'sent_by');
    }

    public function finisher(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'finished_by');
    }
}
