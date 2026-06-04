<?php

namespace App\Private\Models\Treasury;

use App\Traits\InMonthScope;
use App\Traits\InYearScope;
use App\Traits\TrashedAttribute;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Interest Rate
 *
 * @property int $id
 * @property int $applies_in_year
 * @property int $applies_in_month
 * @property float $late_rate
 * @property float $current_rate
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class InterestRate extends Model
{
    use HasFactory, InMonthScope, InYearScope, SoftDeletes, TrashedAttribute;

    protected $fillable = [
        'applies_in_year',
        'applies_in_month',
        'late_rate',
        'current_rate',
    ];

    #[Scope]
    public function forDate(Builder $query, CarbonInterface $date): void
    {
        $query->where('applies_in_year', $date->year)
            ->where('applies_in_month', $date->month);
    }
}
