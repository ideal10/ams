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
    /**
     * @param  list<class-string>  $siblings  Other HasConsecutive models that share this series —
     *                                        their tables stay separate, but numbers are drawn from the same sequence.
     */
    public static function nextConsecutive(int $floor = 1, array $siblings = []): int
    {
        $max = self::lockedMaxConsecutive(static::class);

        foreach ($siblings as $sibling) {
            $max = max($max, self::lockedMaxConsecutive($sibling));
        }

        return max($floor, $max + 1);
    }

    private static function lockedMaxConsecutive(string $class): int
    {
        $query = in_array(SoftDeletes::class, class_uses_recursive($class), true)
            ? $class::withTrashed()
            : $class::query();

        return (int) $query->lockForUpdate()->max('consecutive');
    }
}
