<?php

namespace App\Office\Models\Treasury\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Services\Financiero\Bridge\BridgeCode;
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
 * One message between AMS and Financiero, mostly a booking AMS owes its
 * Contabilidad for a payment or settlement (the postable), with its status and
 * every attempt to send it. Written by `FinancieroPostingRecorder`, sent by
 * `ProcessFinancieroPosting`. The ones Financiero sends are written and applied
 * by `InboundMessages`; only Financiero sends those again.
 *
 * @property string $id
 * @property string|null $type The message, by its name in the contract (`BridgeMessage::TYPE`)
 * @property string $direction `out` to Financiero, `in` from it
 * @property string|null $transaction_id
 * @property string|null $postable_type
 * @property string|null $postable_id
 * @property string|null $document_number Survives the document's row
 * @property FinancieroPostingOperation $operation
 * @property int $booking_cycle How many times the document was booked and reversed before; a voucher and its reversal share it. An invoice's copy keeps its revision here, and a payroll sheet's audit line 0 for its upload and 1 for its void
 * @property FinancieroPostingStatus $status
 * @property string|null $capability What a waiting one needs of Financiero
 * @property string $idempotency_key
 * @property string|null $correlation_id Sent on every try and logged on both sides
 * @property array<string, mixed>|null $payload The body last sent
 * @property string|null $content_hash
 * @property int $attempts
 * @property bool $may_be_booked Whether an earlier try may have been booked, its answer lost or unclear
 * @property CarbonInterface|null $last_attempted_at
 * @property CarbonInterface|null $next_attempt_at When a pending one goes out again
 * @property CarbonInterface|null $first_failed_at
 * @property CarbonInterface|null $posted_at
 * @property array<string, mixed>|null $financiero_reference What Financiero answered it was booked as (receipt ids, voucher number)
 * @property string|null $error_code Its prefix says what to do (`BridgeAnswer`)
 * @property string|null $last_error
 * @property string|null $requested_by The staff user behind it, when there is one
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

    /** The two values of `direction`. */
    public const string OUT = 'out';

    public const string IN = 'in';

    /** Minutes after which a posting still `PROCESSING` is taken for a worker that died. */
    public const STALE_AFTER_MINUTES = 15;

    /** Minutes after which one that has not gone through is shown to staff. */
    public const OVERDUE_AFTER_MINUTES = 60;

    protected $table = 'financiero_postings';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'operation' => FinancieroPostingOperation::class,
            'status' => FinancieroPostingStatus::class,
            'payload' => 'array',
            'may_be_booked' => 'boolean',
            'last_attempted_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'first_failed_at' => 'datetime',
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

    public function requester(): BelongsTo
    {
        return $this->belongsTo(OfficeUser::class, 'requested_by');
    }

    /**
     * Says which document it is about, once a message Financiero sent found it
     * or created it. Left for the caller to save.
     */
    public function pointTo(Model $postable): static
    {
        $this->postable()->associate($postable);

        return $this->fill(['document_number' => $postable->getAttribute('consecutive')]);
    }

    /**
     * The payment or settlement it books, annulled (soft-deleted) ones
     * included: a reversal is posted after its document is annulled.
     */
    public function loadPostable(): ?Model
    {
        if ($this->postable_type === null) {
            return null;
        }

        /** @var Model $model */
        $model = new (self::getActualClassNameForMorph($this->postable_type));

        return $model->newQueryWithoutScopes()->find($this->postable_id);
    }

    /**
     * Every revision of the copy Financiero keeps of an invoice, by its number.
     *
     * @param  Builder<FinancieroPosting>  $query
     */
    public function scopeSyncsOf(Builder $query, string $documentNumber): void
    {
        $query->where('document_number', $documentNumber)->where('operation', FinancieroPostingOperation::SYNC);
    }

    /**
     * Postings staff must act on or know about: failed, to be booked by hand,
     * or taking too long, whatever the reason.
     *
     * @param  Builder<FinancieroPosting>  $query
     */
    public function scopeNeedingAttention(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereIn('status', [FinancieroPostingStatus::FAILED, FinancieroPostingStatus::MANUAL_REQUIRED])
            ->orWhere(fn (Builder $query) => $query
                ->whereIn('status', [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::WAITING, FinancieroPostingStatus::PROCESSING])
                ->overdue()));
    }

    /**
     * Postings trying, or waiting to be tried, for too long.
     *
     * @param  Builder<FinancieroPosting>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereRaw('coalesce(first_failed_at, created_at) < ?', [now()->subMinutes(self::OVERDUE_AFTER_MINUTES)]);
    }

    /**
     * Postings a worker should be sending but apparently is not: pending past
     * their time (the queue job was lost), or processing for too long (the
     * worker died).
     *
     * @param  Builder<FinancieroPosting>  $query
     */
    public function scopeStalled(Builder $query, int $pendingMinutes = 10): void
    {
        $query->where('direction', self::OUT)->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query
                ->where('status', FinancieroPostingStatus::PENDING)
                ->whereRaw('coalesce(next_attempt_at, updated_at) <= ?', [now()->subMinutes($pendingMinutes)]))
            ->orWhere(fn (Builder $query) => $query
                ->where('status', FinancieroPostingStatus::PROCESSING)
                ->where('updated_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))));
    }

    /**
     * Whether a worker may send it, once its turn comes.
     */
    public function isSendable(): bool
    {
        return $this->direction === self::OUT
            && ($this->status === FinancieroPostingStatus::PENDING || ($this->status === FinancieroPostingStatus::PROCESSING && $this->isStale()));
    }

    /**
     * Whether staff may send it again now: it failed, waits, or is stuck.
     */
    public function isRetryable(): bool
    {
        if ($this->operation === FinancieroPostingOperation::MANUAL_BOOKING || $this->direction === self::IN) {
            return false;
        }

        return match ($this->status) {
            FinancieroPostingStatus::FAILED, FinancieroPostingStatus::WAITING => true,
            FinancieroPostingStatus::PENDING => $this->first_failed_at !== null || $this->isStale(),
            FinancieroPostingStatus::PROCESSING => $this->isStale(),
            default => false,
        };
    }

    /**
     * Whether staff may say they booked it by hand in Financiero.
     */
    public function isResolvable(): bool
    {
        return in_array($this->status, [FinancieroPostingStatus::MANUAL_REQUIRED, FinancieroPostingStatus::FAILED, FinancieroPostingStatus::WAITING], true);
    }

    /**
     * Whether Financiero may have booked it, so withdrawing its document takes
     * a reversal.
     */
    public function mayHaveReachedFinanciero(): bool
    {
        return $this->may_be_booked
            || in_array($this->status, [FinancieroPostingStatus::POSTED, FinancieroPostingStatus::FAILED, FinancieroPostingStatus::PROCESSING], true);
    }

    /**
     * Whether it is a booking that can be found missing in Financiero, and
     * then made again: one that went through, or that Financiero refused
     * because it holds it as reversed, which no retry changes.
     */
    public function isRebookable(): bool
    {
        return $this->status === FinancieroPostingStatus::POSTED
            || ($this->status === FinancieroPostingStatus::FAILED && $this->error_code === BridgeCode::BOOKING_REVERSED->value);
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
