<?php

namespace App\Private\Models\Treasury;

use App\Models\Concerns\AuditsChanges;
use App\Traits\HasActiveState;
use App\Traits\InMonthScope;
use App\Traits\InYearScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Interest Rate
 *
 * @property int $id
 * @property bool $is_active
 * @property int $applies_in_year
 * @property int $applies_in_month
 * @property float $late_rate
 * @property float $current_rate
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class InterestRate extends Model
{
    use AuditsChanges, HasActiveState, HasFactory, InMonthScope, InYearScope;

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
