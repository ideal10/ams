<?php

namespace App\Office\Models\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Treasury Ledger Event
 *
 * One thing the treasury ledger must record, saved in the same database
 * transaction as the payment or document it is about. The ledger itself is
 * written after that transaction commits, so it can never undo the payment;
 * an event with no `recorded_at` is one the ledger still owes. Written and
 * processed only by `LedgerOutbox`.
 *
 * @property int $id Also the order events of one stream are recorded in
 * @property string $stream Events of one stream are recorded in order (an agreement and its abonos share one)
 * @property LedgerEventKind $kind
 * @property string $source_type
 * @property string $source_id
 * @property string|null $posting_id The Financiero posting to link to the ledger transaction once it exists
 * @property CarbonInterface $occurred_on
 * @property string|null $created_by
 * @property list<array{fiscal_year: int, concept: string, amount: int|float|string}>|null $allocation How Financiero split a cash receipt, when it said so
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonInterface|null $recorded_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class LedgerEvent extends Model
{
    /** Minutes after which an event never tried is taken for one whose process died. */
    public const OVERDUE_AFTER_MINUTES = 5;

    protected $table = 'treasury_ledger_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => LedgerEventKind::class,
            'occurred_on' => 'date:Y-m-d',
            'allocation' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    /**
     * The payment or document it is about, annulled (soft-deleted) ones included.
     */
    public function loadSource(): ?Model
    {
        /** @var Model $model */
        $model = new (self::getActualClassNameForMorph($this->source_type));

        return $model->newQueryWithoutScopes()->find($this->source_id);
    }

    /**
     * @param  Builder<LedgerEvent>  $query
     */
    public function scopeUnrecorded(Builder $query): void
    {
        $query->whereNull('recorded_at');
    }

    /**
     * Unrecorded events that failed, or that nobody is recording.
     *
     * @param  Builder<LedgerEvent>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereNull('recorded_at')->where(fn (Builder $query) => $query
            ->where('attempts', '>', 0)
            ->orWhere('created_at', '<', now()->subMinutes(self::OVERDUE_AFTER_MINUTES)));
    }

    /**
     * @param  Builder<LedgerEvent>  $query
     */
    public function scopeOfSource(Builder $query, Model $source): void
    {
        $query->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey());
    }
}
