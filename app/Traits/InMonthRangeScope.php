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
    protected $applies_from_month_column = 'applies_from_month';
    protected $applies_to_month_column = 'applies_to_month';
    protected $applies_from_month_nullable = true;
    protected $applies_to_month_nullable = true;

    protected function scopeInMonthRange(Builder $q, int $month): void
    {
        $q
            ->where(fn ($q) => $q
                ->where($this->applies_from_month_column, '<=', $month)
                ->when(
                    $this->applies_from_month_nullable,
                    fn ($q) => $q->orWhereNull($this->applies_from_month_column)
                )
            )
            ->where(fn ($q) => $q
                ->where($this->applies_to_month_column, '>=', $month)
                ->when(
                    $this->applies_to_month_nullable,
                    fn ($q) => $q->orWhereNull($this->applies_to_month_column)
                )
            );
    }
}
