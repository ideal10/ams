<?php

namespace App\Organization\Models\Treasury\PropertyTaxSettings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Organization\Enums\Treasury\PropertyTaxSettings\PropertyTaxRateFilterType;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Property Tax Rate Filter
 *
 * @property int $id
 * @property string $name
 * @property \App\Organization\Enums\Treasury\PropertyTaxSettings\PropertyTaxRateFilterType $type
 * @property array $values
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxRateFilter extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['type', 'values'];

    protected function casts(): array
    {
        return [
            'type' => PropertyTaxRateFilterType::class,
            'values' => 'array',
        ];
    }

    public function rates(): BelongsToMany
    {
        return $this->belongsToMany(
            PropertyTaxRateSetting::class,
            'property_tax_filter_rate',
            'filter_id',
            'rate_id'
        );
    }
}
