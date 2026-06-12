<?php

namespace App\Private\Models\Treasury;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Currency Unit Range
 *
 * This model represents a range of currency units, typically used for defining
 * valuation ranges in financial applications.
 *
 * @property int $id
 * @property string $name
 * @property float|null $start
 * @property float|null $end
 * @property bool $is_from_infinity Indicates if the range starts from infinity (`start` is null).
 * @property bool $is_to_infinity Indicates if the range ends at infinity (`end` is null).
 * @property CurrencyUnit|null $currency_unit The currency unit associated with this range, if null it means the range is expressed in decimal units.
 * @property int|null $unit_id
 * @property bool $is_decimal_unit Indicates if the range is expressed in decimal units (no currency unit).
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class CurrencyUnitRange extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'start', 'end', 'unit_id'];

    protected $appends = ['is_from_infinity', 'is_to_infinity'];

    public function isInRange(float $value): bool
    {
        $value = $this->currency_unit ? $this->currency_unit->exchangeFrom($value) : $value;

        return ($this->start === null || $value >= $this->start) &&
                ($this->end === null || $value <= $this->end);
    }

    protected function isFromInfinity(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->start === null,
        );
    }

    protected function isToInfinity(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->end === null,
        );
    }

    protected function isDecimalUnit(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->currency_unit === null,
        );
    }

    public function currency_unit(): BelongsTo
    {
        return $this->belongsTo(CurrencyUnit::class, 'unit_id');
    }
}
