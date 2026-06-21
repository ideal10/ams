<?php

namespace App\Private\Models\Treasury;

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
    use HasActiveState, HasFactory;

    protected $table = 'fiscal_units';

    protected $fillable = ['name'];

    protected $appends = ['latest_value'];

    public function exchangeFrom(float $value): float
    {
        $latestValue = $this->latest_value;

        if ($latestValue === null) {
            return $value;
        }

        return $value / $latestValue->value;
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
