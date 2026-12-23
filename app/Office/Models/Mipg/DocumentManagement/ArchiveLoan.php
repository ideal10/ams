<?php

namespace App\Office\Models\Mipg\DocumentManagement;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveLoanStatus;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A paper file lent to an employee, written only by `ArchiveLoanWriter`.
 *
 * @property string $id
 * @property int $year
 * @property int $sequence
 * @property string $number
 * @property string $archive_file_id
 * @property string $borrower_identification
 * @property string $borrower_name
 * @property string $reason
 * @property CarbonInterface $due_on
 * @property ArchiveLoanStatus $status
 * @property int $folios
 * @property string $requested_by
 * @property string|null $delivered_by
 * @property CarbonInterface|null $delivered_at
 * @property string|null $finished_by
 * @property CarbonInterface|null $finished_at
 * @property string $note
 * @property CarbonInterface|null $created_at
 * @property-read ArchiveFile $file
 * @property-read OfficeUser $requester
 * @property-read OfficeUser|null $deliverer
 * @property-read OfficeUser|null $finisher
 */
class ArchiveLoan extends Model
{
    use AuditsChanges, HasUlids;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'requested'];

    protected function casts(): array
    {
        return [
            'year' => 'integer', 'sequence' => 'integer', 'due_on' => 'date:Y-m-d', 'status' => ArchiveLoanStatus::class, 'folios' => 'integer', 'delivered_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    /** The file is audited by its number, which the writer adds. */
    protected function auditExcludedAttributes(): array
    {
        return ['year', 'sequence', 'archive_file_id', 'requested_by', 'delivered_by', 'delivered_at', 'finished_by', 'finished_at'];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ArchiveFile::class, 'archive_file_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'requested_by');
    }

    public function deliverer(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'delivered_by');
    }

    public function finisher(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'finished_by');
    }

    /** The status people see: a delivered one is overdue after its day. */
    public function currentStatus(): ArchiveLoanStatus
    {
        return $this->status === ArchiveLoanStatus::Delivered && $this->due_on->toDateString() < ArchiveClock::today() ? ArchiveLoanStatus::Overdue : $this->status;
    }

    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->where('status', ArchiveLoanStatus::Delivered)->where('due_on', '<', ArchiveClock::today());
    }
}
