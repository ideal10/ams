<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasIsTrashedAttribute;
use App\Traits\InMonthScope;
use App\Traits\InYearScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use App\Helpers\Round;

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

    public function dailyMoratorioInteres(): float
    {
        $is_leap = !($this->vigencia % 4) && ($this->vigencia % 100 || !($this->vigencia % 400));

        $days = $is_leap ? 366.0 : 365.0;

        return $this->moratorio / $days;
    }

    /**
     * Get the days of mora between two dates as a floored value, returns an always positive float value, or zero
     *
     * Negative values become zero, meaning that if the `$from` date is greater than the `$to` date, the result will be zero.
     */
    public static function diasMora(Carbon $from, ?Carbon $to = null) : float
    {
        $diff = floor($from->diffInDays($to ?? now()));

        return $diff > 0.0 ? $diff : 0.0;
    }

    public static function calculateMoratorio(float $deuda, Carbon $from, ?Carbon $to = null, ?Collection $intereses = null): float
    {
        $to ??= now();

        return Round::pesos(
            ($deuda * static::diasMora($from, $to) * static::getInteresVigente($to, $intereses)->dailyMoratorioInteres()) / 100
        );

        /* deprecated:
        $intereses ??= self::whereBetween('vigencia', [$from->year, $to->year])->get();

        $total = 0.0;

        $period = CarbonPeriod::create($from, '1 month', $to->subDay());

        foreach ($period as $d) {
            $interes = self::getInteresVigente($d, $intereses);

            if ($interes !== null) {
                $days = $d->year == $to->year && $d->month == $to->month
                    ? $to->day
                    : $d->copy()->endOfMonth()->day;

                $total += ($interes->dailyMoratorioInteres() * $days * $deuda) / 100;
            }
        }

        return Round::pesos($total);
        */
    }
}
