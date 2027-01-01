<?php

namespace App\Office\Models\Treasury\Financiero;

use App\Models\Concerns\AuditsChanges;
use App\Office\Enums\Treasury\FinancieroDifferenceKind;
use App\Office\Enums\Treasury\FinancieroDifferenceStatus;
use App\Office\Models\OfficeUser;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Financiero Difference
 *
 * Something AMS and Financiero do not say alike of one document, found by the
 * daily comparison. Written by `FinancieroDifferences`.
 *
 * @property string $id
 * @property FinancieroDifferenceKind $kind
 * @property string $document_type By its name in the contract (`invoice`, `electronic_payment`, `payment_receipt`...)
 * @property string $document_number Its number in both, or the id of an electronic payment; a receipt's is Financiero's
 * @property array<string, mixed>|null $ams What AMS says; null when it has no such document
 * @property array<string, mixed>|null $financiero What Financiero says; null when it has nothing
 * @property FinancieroDifferenceStatus $status
 * @property CarbonInterface $first_seen_at
 * @property CarbonInterface $last_seen_at
 * @property string|null $posting_id The message that repairs it
 * @property string|null $resolved_by
 * @property string|null $note
 * @property FinancieroPosting|null $posting
 */
class FinancieroDifference extends Model
{
    use AuditsChanges, HasUlids;

    /**
     * The comparison that finds it is not logged; what was decided about it is.
     *
     * @var list<string>
     */
    protected static array $recordEvents = ['updated'];

    protected $table = 'financiero_differences';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => FinancieroDifferenceKind::class,
            'status' => FinancieroDifferenceStatus::class,
            'ams' => 'array',
            'financiero' => 'array',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function auditedAttributes(): array
    {
        return ['status', 'resolved_by', 'note'];
    }

    public function posting(): BelongsTo
    {
        return $this->belongsTo(FinancieroPosting::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'resolved_by');
    }

    /**
     * The message that repaired a difference went through.
     */
    public static function repairedBy(FinancieroPosting $posting): void
    {
        static::query()
            ->where('posting_id', $posting->id)
            ->whereIn('status', [FinancieroDifferenceStatus::OPEN, FinancieroDifferenceStatus::APPROVED])
            ->update(['status' => FinancieroDifferenceStatus::REPAIRED]);
    }
}
