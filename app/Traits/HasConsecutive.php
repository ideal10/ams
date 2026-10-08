<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Hands out the next number of a per-document `consecutive` series.
 *
 * Soft-deleted rows are counted: an annulled document keeps its number, so the
 * next one never reuses it (consecutives end up on barcodes and are how
 * financiero and eCollect identify a document). The row lock only holds inside
 * a transaction, so callers must be in one.
 */
trait HasConsecutive
{
    public static function nextConsecutive(int $floor = 1): int
    {
        $query = in_array(SoftDeletes::class, class_uses_recursive(static::class), true)
            ? static::withTrashed()
            : static::query();

        return max($floor, ((int) $query->lockForUpdate()->max('consecutive')) + 1);
    }
}
