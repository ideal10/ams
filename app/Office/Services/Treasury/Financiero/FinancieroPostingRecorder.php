<?php

namespace App\Office\Services\Treasury\Financiero;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Writes the Financiero posting log. Called inside the transaction that
 * records the payment or settlement, so the posting exists exactly when the
 * payment does (an outbox): the queue job is only dispatched once that
 * transaction commits, and a lost job is picked up again by
 * `treasury:dispatch-stalled-postings`.
 *
 * A posting is keyed by its postable, its operation and how many times the
 * opposite operation was already recorded for it, so asking twice for the
 * same booking returns the first posting, while a voucher after a reversal
 * (a restored settlement) gets a new one.
 */
class FinancieroPostingRecorder
{
    /**
     * A booking AMS sends: queued, then sent by `ProcessFinancieroPosting`.
     */
    public function queue(Model $postable, FinancieroPostingOperation $operation, ?Transaction $transaction = null): FinancieroPosting
    {
        $posting = $this->firstOrCreate($postable, $operation, $this->key($postable, $operation), [
            'status' => FinancieroPostingStatus::PENDING,
            'transaction_id' => $transaction?->id,
        ]);

        // A voucher skipped because its document was annulled before it went out is due again once the document is restored.
        if ($posting->status === FinancieroPostingStatus::SKIPPED) {
            $posting->update(['status' => FinancieroPostingStatus::PENDING]);
        } elseif (! $posting->wasRecentlyCreated) {
            return $posting;
        }

        ProcessFinancieroPosting::dispatch($posting)->afterCommit();

        return $posting;
    }

    /**
     * A booking Financiero made first (a cash-desk receipt), with what it was booked as.
     *
     * @param  array<string, mixed>  $reference
     */
    public function external(Model $postable, array $reference, ?Transaction $transaction = null): FinancieroPosting
    {
        return $this->firstOrCreate($postable, FinancieroPostingOperation::VOUCHER, $this->key($postable, FinancieroPostingOperation::VOUCHER), [
            'status' => FinancieroPostingStatus::EXTERNAL,
            'transaction_id' => $transaction?->id,
            'financiero_reference' => $reference,
            'posted_at' => now(),
        ]);
    }

    /**
     * A booking Financiero has no endpoint for, which staff must make by hand.
     *
     * @param  string  $purpose  what must be booked, e.g. `booking` or `reversal`; part of the key
     * @param  array<string, mixed>  $reference  what staff need to find it in Financiero
     */
    public function manual(Model $postable, string $purpose, array $reference = [], ?Transaction $transaction = null): FinancieroPosting
    {
        $key = sprintf('%s:%s:%s:%s', $postable->getMorphClass(), $postable->getKey(), FinancieroPostingOperation::MANUAL_BOOKING->value, $purpose);

        return $this->firstOrCreate($postable, FinancieroPostingOperation::MANUAL_BOOKING, $key, [
            'status' => FinancieroPostingStatus::MANUAL_REQUIRED,
            'transaction_id' => $transaction?->id,
            'financiero_reference' => $reference === [] ? null : $reference,
        ]);
    }

    /**
     * A posting whose outcome is already known, for postings rebuilt from
     * the sync columns AMS kept before the posting log. Nothing is queued.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function adopt(Model $postable, FinancieroPostingOperation $operation, FinancieroPostingStatus $status, array $attributes = []): FinancieroPosting
    {
        return $this->firstOrCreate($postable, $operation, $this->key($postable, $operation), ['status' => $status, ...$attributes]);
    }

    /**
     * The postable's latest posting of the operation, if any.
     */
    public function latest(Model $postable, FinancieroPostingOperation $operation): ?FinancieroPosting
    {
        return FinancieroPosting::query()
            ->where('postable_type', $postable->getMorphClass())
            ->where('postable_id', $postable->getKey())
            ->where('operation', $operation)
            ->latest('created_at')
            ->latest('id')
            ->first();
    }

    private function key(Model $postable, FinancieroPostingOperation $operation): string
    {
        $opposite = $operation === FinancieroPostingOperation::VOUCHER
            ? FinancieroPostingOperation::VOUCHER_REVERSAL
            : FinancieroPostingOperation::VOUCHER;

        $cycle = FinancieroPosting::query()
            ->where('postable_type', $postable->getMorphClass())
            ->where('postable_id', $postable->getKey())
            ->where('operation', $opposite)
            ->count();

        // A reversal pairs with the voucher before it, so it shares that voucher's cycle.
        if ($operation === FinancieroPostingOperation::VOUCHER_REVERSAL) {
            $cycle = max(0, $cycle - 1);
        }

        return sprintf('%s:%s:%s:%d', $postable->getMorphClass(), $postable->getKey(), $operation->value, $cycle);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function firstOrCreate(Model $postable, FinancieroPostingOperation $operation, string $key, array $attributes): FinancieroPosting
    {
        $existing = FinancieroPosting::query()->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return FinancieroPosting::query()->create([
                'postable_type' => $postable->getMorphClass(),
                'postable_id' => $postable->getKey(),
                'operation' => $operation,
                'idempotency_key' => $key,
                ...$attributes,
            ]);
        } catch (UniqueConstraintViolationException) {
            return FinancieroPosting::query()->where('idempotency_key', $key)->firstOrFail();
        }
    }
}
