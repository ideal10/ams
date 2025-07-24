<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Currency Unit
 *
 * @property int $id
 * @property string $name
 * @property \Illuminate\Database\Eloquent\Collection $values
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CurrencyUnit extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name'];

    public function values(): HasMany
    {
        return $this->hasMany(CurrencyUnitValue::class);
    }
}
