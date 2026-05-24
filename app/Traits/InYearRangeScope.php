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
    protected $applies_from_year_column = 'applies_from_year';
    protected $applies_to_year_column = 'applies_to_year';
    protected $applies_from_year_nullable = true;
    protected $applies_to_year_nullable = true;

    protected function scopeInYearRange(Builder $q, int $year): void
    {
        $q
            ->where(fn ($q) => $q
                ->where($this->applies_from_year_column, '<=', $year)
                ->when(
                    $this->applies_from_year_nullable,
                    fn ($q) => $q->orWhereNull($this->applies_from_year_column)
                )
            )
            ->where(fn ($q) => $q
                ->where($this->applies_to_year_column, '>=', $year)
                ->when(
                    $this->applies_to_year_nullable,
                    fn ($q) => $q->orWhereNull($this->applies_to_year_column)
                )
            );
    }
}
