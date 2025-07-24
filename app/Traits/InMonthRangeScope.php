<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
/**
 * Trait InMonthRangeScope
 *
 * This trait provides a scope to filter models based on the month they apply to.
 * Assumes that null values mean that the range is open-ended.
 */
trait InMonthRangeScope
{
    protected function scopeInMonthRange(Builder $query, int $month): void
    {
        $query
            ->where(function ($q) use ($month) {
                $q->whereNull('applies_from_month')
                    ->orWhere('applies_from_month', '<=', $month);
            })
            ->where(function ($q) use ($month) {
                $q->whereNull('applies_to_month')
                    ->orWhere('applies_to_month', '>=', $month);
            });
    }
}
