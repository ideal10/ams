<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasIsTrashedAttribute;
use App\Traits\InMonthScope;
use App\Traits\InYearScope;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Interest Rate
 *
 * @property int $id
 * @property int $applies_in_year
 * @property int $applies_in_month
 * @property float $late_rate
 * @property float $current_rate
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class InterestRate extends Model
{
    use HasFactory, SoftDeletes, HasIsTrashedAttribute, InYearScope, InMonthScope;

    protected $fillable = [
        'applies_in_year',
        'applies_in_month',
        'late_rate',
        'current_rate'
    ];

    #[Scope]
    public function forDate(Builder $query, Carbon $date): void
    {
        $query->where('applies_in_year', $date->year)
            ->where('applies_in_month', $date->month);
    }
}
