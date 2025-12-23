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
    protected $applies_in_month_column = 'applies_in_month';
    protected $applies_in_month_nullable = true;

    protected function scopeInMonth(Builder $q, int $month): void
    {
        $q
            ->where($this->applies_in_month_column, $month)
            ->when(
                $this->applies_in_month_nullable,
                fn ($q) => $q->orWhereNull($this->applies_in_month_column)
            );
    }
}
