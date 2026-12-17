<?php

namespace App\Office\Models\Treasury\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Ledger\Transaction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Financiero Posting
 *
 * One booking AMS owes Financiero's Contabilidad for a payment or settlement
 * (the postable), with its status and every attempt to send it. Written by
 * `FinancieroPostingRecorder`, sent by `ProcessFinancieroPosting`.
 *
 * @property string $id
 * @property string|null $transaction_id
 * @property string $postable_type
 * @property string $postable_id
 * @property FinancieroPostingOperation $operation
 * @property int $booking_cycle How many times the document was booked and reversed before; a voucher and its reversal share it
 * @property FinancieroPostingStatus $status
 * @property string $idempotency_key
 * @property int $attempts
 * @property CarbonInterface|null $last_attempted_at
 * @property CarbonInterface|null $posted_at
 * @property array<string, mixed>|null $financiero_reference What Financiero answered it was booked as (receipt ids, voucher number)
 * @property string|null $last_error
 * @property string|null $resolved_by
 * @property string|null $resolution_note
 * @property Model|null $postable
 * @property Collection<int, FinancieroPostingAttempt> $attemptLog
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class FinancieroPosting extends Model
{
    use HasUlids;

    /** Minutes after which a posting still `PROCESSING` is taken for a worker that died. */
    public const STALE_AFTER_MINUTES = 15;

    protected $table = 'financiero_postings';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'operation' => FinancieroPostingOperation::class,
            'status' => FinancieroPostingStatus::class,
            'last_attempted_at' => 'datetime',
            'posted_at' => 'datetime',
            'financiero_reference' => 'array',
        ];
    }

    public function postable(): MorphTo
    {
        return $this->morphTo();
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function attemptLog(): HasMany
    {
        return $this->hasMany(FinancieroPostingAttempt::class, 'posting_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'resolved_by');
    }

    /**
     * The payment or settlement it books, annulled (soft-deleted) ones
     * included: a reversal is posted after its document is annulled.
     */
    public function loadPostable(): ?Model
    {
        /** @var Model $model */
        $model = new (self::getActualClassNameForMorph($this->postable_type));

        return $model->newQueryWithoutScopes()->find($this->postable_id);
    }

    /**
     * Postings that still need someone to act: failed, or to be booked by hand.
     *
     * @param  Builder<FinancieroPosting>  $query
     */
    public function scopeNeedingAttention(Builder $query): void
    {
        $query->whereIn('status', [FinancieroPostingStatus::FAILED, FinancieroPostingStatus::MANUAL_REQUIRED]);
    }

    /**
     * Postings a worker should be sending but apparently is not: pending for
     * a while (the queue job was lost), or processing for too long (the
     * worker died).
     *
     * @param  Builder<FinancieroPosting>  $query
     */
    public function scopeStalled(Builder $query, int $pendingMinutes = 10): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query
                ->where('status', FinancieroPostingStatus::PENDING)
                ->where('updated_at', '<', now()->subMinutes($pendingMinutes)))
            ->orWhere(fn (Builder $query) => $query
                ->where('status', FinancieroPostingStatus::PROCESSING)
                ->where('updated_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))));
    }

    /**
     * Whether a worker may send it now.
     */
    public function isSendable(): bool
    {
        return match ($this->status) {
            FinancieroPostingStatus::PENDING, FinancieroPostingStatus::FAILED => true,
            FinancieroPostingStatus::PROCESSING => $this->isStale(),
            default => false,
        };
    }

    /**
     * Whether staff may queue it again: it failed, or it is stuck.
     */
    public function isRetryable(): bool
    {
        return $this->operation !== FinancieroPostingOperation::MANUAL_BOOKING
            && ($this->status === FinancieroPostingStatus::FAILED
                || (in_array($this->status, [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::PROCESSING], true) && $this->isStale()));
    }

    public function isResolvable(): bool
    {
        return $this->status === FinancieroPostingStatus::MANUAL_REQUIRED;
    }

    /**
     * Whether Financiero may have booked it: it was sent at least once, even if
     * the answer was an error or staff asked for a retry that has not started.
     */
    public function mayHaveReachedFinanciero(): bool
    {
        return in_array($this->status, [FinancieroPostingStatus::POSTED, FinancieroPostingStatus::FAILED, FinancieroPostingStatus::PROCESSING], true)
            || ($this->status === FinancieroPostingStatus::PENDING && $this->attempts > 0);
    }

    /**
     * Seconds until a posting being sent is taken for one whose worker died.
     */
    public function secondsUntilStale(): int
    {
        return (int) max(1, ceil(now()->diffInSeconds($this->updated_at->addMinutes(self::STALE_AFTER_MINUTES), false)) + 1);
    }

    private function isStale(): bool
    {
        return $this->updated_at === null || $this->updated_at->lt(now()->subMinutes(self::STALE_AFTER_MINUTES));
    }
}
