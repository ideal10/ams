<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
/**
 * Trait InYearRangeScope
 *
 * This trait provides a scope to filter models based on the year they apply to.
 * Assumes that null values mean that the range is open-ended.
 */
trait InYearRangeScope
{
    protected function scopeInYearRange(Builder $query, int $year): void
    {
        $query
            ->where(function ($q) use ($year) {
                $q->whereNull('applies_from_year')
                    ->orWhere('applies_from_year', '<=', $year);
            })
            ->where(function ($q) use ($year) {
                $q->whereNull('applies_to_year')
                    ->orWhere('applies_to_year', '>=', $year);
            });
    }
}
