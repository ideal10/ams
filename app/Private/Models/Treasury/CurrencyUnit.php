<?php

namespace App\Private\Models\Treasury;

use App\Traits\TrashedAttribute;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Currency Unit
 *
 * @property int $id
 * @property string $name
 * @property CurrencyUnitValue|null $latest_value
 * @property Collection<CurrencyUnitValue> $values
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class CurrencyUnit extends Model
{
    use HasFactory, SoftDeletes, TrashedAttribute;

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
        return $this->hasMany(CurrencyUnitValue::class, 'unit_id');
    }
}
