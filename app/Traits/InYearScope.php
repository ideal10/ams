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
    protected function scopeInYear(Builder $query, int $year): void
    {
        $query->where('applies_in_year', $year);
    }
}
