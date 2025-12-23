<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
/**
 * Trait InYearScope
 *
 * This trait provides a scope to filter models based on the year they apply to.
 */
trait InYearScope
{
    protected $applies_in_year_column = 'applies_in_year';
    protected $applies_in_year_nullable = true;

    protected function scopeInYear(Builder $q, int $year): void
    {
        $q
            ->where($this->applies_in_year_column, $year)
            ->when(
                $this->applies_in_year_nullable,
                fn ($q) => $q->orWhereNull($this->applies_in_year_column)
            );
    }
}
