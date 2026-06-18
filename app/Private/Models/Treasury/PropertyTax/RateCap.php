<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Enums\Treasury\PropertyTax\RateCapType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Rate Cap
 *
 * @property int $id
 * @property string $name
 * @property RateCapType $type
 * @property array $values
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class RateCap extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'property_tax_rate_caps';

    protected $fillable = ['type', 'values', 'priority'];

    protected function casts(): array
    {
        return [
            'type' => RateCapType::class,
            'values' => 'array',
            'priority' => 'integer',
        ];
    }

    public function rates(): MorphToMany
    {
        return $this->morphToMany(
            RateSetting::class,
            'modifier',
            'property_tax_rate_modifiers',
            'modifier_id',
            'rate_id'
        );
    }
}
