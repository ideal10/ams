<?php

namespace App\Organization\Models\Treasury\Settings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Currency Unit Range
 *
 * This model represents a range of currency units, typically used for defining
 * valuation ranges in financial applications.
 *
 * @property int $id
 * @property string $name
 * @property float|null $from_value
 * @property float|null $to_value
 * @property bool $is_from_infinity Indicates if the range starts from infinity (null from_value).
 * @property bool $is_to_infinity Indicates if the range ends at infinity (null to_value).
 * @property \App\Organization\Models\Treasury\CurrencyUnit|null $currency_unit The currency unit associated with this range, if null it means the range is expressed in decimal units.
 * @property int|null $currency_unit_id
 * @property bool $is_decimal_unit Indicates if the range is expressed in decimal units (no currency unit).
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CurrencyUnitRange extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'from_value', 'to_value', 'currency_unit_id'];
    protected $appends = ['is_from_infinity', 'is_to_infinity'];

    protected function isFromInfinity(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->from_value === null,
        );
    }

    protected function isToInfinity(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->to_value === null,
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
        return $this->belongsTo(CurrencyUnit::class);
    }
}
