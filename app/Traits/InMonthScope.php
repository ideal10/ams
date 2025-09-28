<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

/**
 * Trait InMonthScope
 *
 * This trait provides a scope to filter models based on the month they apply to.
 */
trait InMonthScope
{
    protected function scopeInMonth(Builder $query, int $month): void
    {
        $query->where('applies_in_month', $month);
    }
}
