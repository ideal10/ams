<?php

namespace App\Organization\Models\Treasury\Settings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\TrashedAttribute;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Currency Unit
 *
 * @property int $id
 * @property string $name
 * @property \App\Organization\Models\Treasury\CurrencyUnitValue|null $latest_value
 * @property \Illuminate\Database\Eloquent\Collection<\App\Organization\Models\Treasury\CurrencyUnitValue> $values
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CurrencyUnit extends Model
{
    use HasFactory, SoftDeletes, TrashedAttribute;

    protected $fillable = ['name'];
    protected $appends = ['latest_value'];

    protected function latestValue(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->values()->latest()->first(),
        );
    }

    public function values(): HasMany
    {
        return $this->hasMany(CurrencyUnitValue::class);
    }
}
