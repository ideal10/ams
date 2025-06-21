<?php

namespace App\Organization\Models\Tesoreria;

use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Descuento extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'es_nacional',
        'hasta',
        'porcentaje',
    ];

    public static function getDescuentoIntereses($now = null)
    {
        $now ??= now();

        // find nacional descuento
        $nacional = static::where('es_nacional', true)
            ->where('hasta', '<=', $now->year)
            ->orderByDesc('hasta')
            ->first();

        return $nacional?->porcentaje ?? 0;
    }

    public static function getDescuentoIncentivo($now = null)
    {
        $now ??= now();

        // find descuento for month
        $incentivo = static::where('es_nacional', false)
            ->where('hasta', '>=', $now->month)
            ->orderBy('hasta')
            ->first();

        return $incentivo?->porcentaje ?? -1;
    }

    public static function getLastDescuentoIncentivo() {
        return static::where('es_nacional', false)
            ->orderBy('hasta', 'desc')
            ->first();
    }

    public static function getNextDescuentoIncentivo($now = null) {
        $now ??= now();

        return static::where('es_nacional', false)
            ->where('hasta', '>=', $now->month)
            ->orderBy('hasta')
            ->first();
    }

    public static function lastDay($now = null): Carbon
    {
        $now ??= now();

        $nextDescuento = static::getNextDescuentoIncentivo();

        return $nextDescuento !== null ?
            Carbon::create($now->year, $nextDescuento->hasta)->endOfMonth() : Carbon::createMidnightDate($now->year);
    }
}
