<?php

namespace App\Private\Models\Treasury;

use App\Traits\HasActiveState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fiscal Unit Range
 *
 * This model represents a range of fiscal units, typically used for defining
 * valuation ranges in financial applications.
 *
 * @property int $id
 * @property bool $is_active
 * @property string $name
 * @property float|null $start
 * @property float|null $end
 * @property bool $is_from_infinity Indicates if the range starts from infinity (`start` is null).
 * @property bool $is_to_infinity Indicates if the range ends at infinity (`end` is null).
 * @property FiscalUnit|null $fiscal_unit The fiscal unit associated with this range, if null it means the range is expressed in decimal units.
 * @property int|null $unit_id
 * @property bool $is_decimal_unit Indicates if the range is expressed in decimal units (no fiscal unit).
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class FiscalUnitRange extends Model
{
    use HasActiveState, HasFactory;

    protected $table = 'fiscal_unit_ranges';

    protected $fillable = ['name', 'start', 'end', 'unit_id'];

    protected $appends = ['is_from_infinity', 'is_to_infinity'];

    public function isInRange(float $value): bool
    {
        $value = $this->fiscal_unit ? $this->fiscal_unit->exchangeFrom($value) : $value;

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
            get: fn () => $this->fiscal_unit === null,
        );
    }

    public function fiscal_unit(): BelongsTo
    {
        return $this->belongsTo(FiscalUnit::class, 'unit_id');
    }
}
