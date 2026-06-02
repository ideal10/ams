<?php

namespace App\Private\Models\Treasury\PropertyTax;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Private\Enums\Treasury\PropertyTax\RateFilterType;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Property Tax Rate Filter
 *
 * @property int $id
 * @property string $name
 * @property \App\Private\Enums\Treasury\PropertyTax\RateFilterType $type
 * @property array $values
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class RateFilter extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['type', 'values'];

    protected function casts(): array
    {
        return [
            'type' => RateFilterType::class,
            'values' => 'array',
        ];
    }

    public function rates(): BelongsToMany
    {
        return $this->belongsToMany(
            RateSetting::class,
            'property_tax_filter_rate',
            'filter_id',
            'rate_id'
        );
    }
}
