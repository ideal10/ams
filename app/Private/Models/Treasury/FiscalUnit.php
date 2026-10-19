<?php

namespace App\Private\Models\Treasury;

use App\Models\Concerns\AuditsChanges;
use App\Traits\HasActiveState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fiscal Unit
 *
 * @property int $id
 * @property bool $is_active
 * @property string $name
 * @property FiscalUnitValue|null $latest_value
 * @property Collection<FiscalUnitValue> $values
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class FiscalUnit extends Model
{
    use AuditsChanges, HasActiveState, HasFactory;

    protected $table = 'fiscal_units';

    protected $fillable = ['name'];

    protected $appends = ['latest_value'];

    /**
     * Express a currency amount in this unit. With a fiscal year the unit's value for that year is
     * used (or, if the year has none yet, the latest earlier one), because a 2019 appraisal is
     * measured in 2019 UVT; without one, the latest value. A unit with no values is the plain currency.
     */
    public function exchangeFrom(float $value, ?int $year = null): float
    {
        $unitValue = $year === null
            ? $this->latest_value
            : $this->values()->where('applies_in_year', '<=', $year)->orderByDesc('applies_in_year')->first();

        if ($unitValue === null) {
            return $value;
        }

        return $value / $unitValue->value;
    }

    protected function latestValue(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->values()->latest()->first(),
        );
    }

    public function values(): HasMany
    {
        return $this->hasMany(FiscalUnitValue::class, 'unit_id');
    }
}
