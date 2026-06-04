<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Enums\Treasury\PropertyTax\RateFilterType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Rate Filter
 *
 * @property int $id
 * @property string $name
 * @property RateFilterType $type
 * @property array $values
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class RateFilter extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'property_tax_rate_filters';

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
