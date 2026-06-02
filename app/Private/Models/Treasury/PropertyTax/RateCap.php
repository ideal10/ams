<?php

namespace App\Private\Models\Treasury\PropertyTax;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Private\Enums\Treasury\PropertyTax\RateCapType;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Property Tax Rate Cap
 *
 * @property int $id
 * @property string $name
 * @property \App\Private\Enums\Treasury\PropertyTax\RateCapType $type
 * @property array $values
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class RateCap extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['type', 'values'];

    protected function casts(): array
    {
        return [
            'type' => RateCapType::class,
            'values' => 'array',
        ];
    }

    public function rates(): BelongsToMany
    {
        return $this->belongsToMany(
            RateSetting::class,
            'property_tax_cap_rate',
            'cap_id',
            'rate_id'
        );
    }
}
