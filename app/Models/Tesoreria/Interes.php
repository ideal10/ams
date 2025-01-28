<?php

namespace App\Models\Tesoreria;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Helpers\Round;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Interes extends Model
{
    use HasFactory, SoftDeletes;

    static protected $intereses;

    protected $fillable = [
        'vigencia',
        'mes',
        'moratorio',
        'corriente'
    ];

    public function dailyMoratorioInteres(): float
    {
        $is_leap = !($this->vigencia % 4) && ($this->vigencia % 100 || !($this->vigencia % 400));

        $days = $is_leap ? 366 : 365;

        return $this->moratorio / $days;
    }

    /**
     * Get the days of mora between two dates, returns an always positive float value, or zero
     */
    public static function diasMoraFloat(Carbon $from, ?Carbon $to = null) : float
    {
        $diff = $from->diffInDays($to ?? now());

        if ($diff < 0.0) $diff = 0.0;

        return $diff;
    }

    /**
     * Get the days of mora between two dates, returns an always positive integer value, or zero
     */
    public static function diasMora(Carbon $from, ?Carbon $to = null, $mode = PHP_ROUND_HALF_DOWN) : int
    {
        return intval(round(static::diasMoraFloat($from, $to), mode: $mode));
    }

    public static function getInteresVigente(Carbon $date = null, Collection $intereses = null)
    {
        $date ??= now();
        $intereses ??= static::all();

        return $intereses->where('vigencia', $date->year)->firstWhere('mes', $date->month);
    }

    public static function calculateMoratorio(float $deuda, Carbon $from, ?Carbon $to = null, ?Collection $intereses = null)
    {
        $to ??= now();

        return Round::pesos(
            ($deuda * static::diasMoraFloat($from, $to) * static::getInteresVigente($to, $intereses)->dailyMoratorioInteres()) / 100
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
