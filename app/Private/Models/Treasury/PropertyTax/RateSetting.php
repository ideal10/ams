<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Traits\InMonthRangeScope;
use App\Traits\InYearRangeScope;
use App\Traits\TrashedAttribute;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Property Tax Rate Setting
 *
 * @property int $id
 * @property string $type The type of tax (e.g., property, fire_department, environmental, street_lightning)
 * @property float $value The tax rate value
 * @property float|null $min_value The minimum result value for the rate
 * @property float $divisor A divisor for the rate, e.g., 100 for percentage rates
 * @property int $applies_from_year
 * @property int|null $applies_to_year
 * @property int|null $applies_from_month
 * @property int|null $applies_to_month
 * @property bool $has_incentive_discount
 * @property bool $has_interest
 * @property bool $has_interest_discount
 * @property Statute $statute
 * @property Collection<RateFilter> $filters
 * @property Collection<RateCap> $caps
 * @property RateSetting|null $parent Apply this rate to the result of this parent rate setting
 * @property int $statute_id
 * @property int|null $parent_rate_id
 * @property string|null $parent_rate_type
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class RateSetting extends Model
{
    use HasFactory, InMonthRangeScope, InYearRangeScope, SoftDeletes, TrashedAttribute;

    protected $table = 'property_tax_rate_settings';

    protected $fillable = [
        'type',
        'value',
        'min_value',
        'divisor',
        'applies_from_year',
        'applies_to_year',
        'applies_from_month',
        'applies_to_month',
        'has_incentive_discount',
        'has_interest',
        'has_interest_discount',
        'statute_id',
        'parent_rate_id',
        'parent_rate_type',
    ];

    public function statute(): BelongsTo
    {
        return $this->belongsTo(Statute::class);
    }

    public function filters(): MorphToMany
    {
        return $this->morphedByMany(
            RateFilter::class,
            'modifier',
            'property_tax_rate_modifiers',
            'rate_id',
            'modifier_id'
        );
    }

    public function caps(): MorphToMany
    {
        return $this->morphedByMany(
            RateCap::class,
            'modifier',
            'property_tax_rate_modifiers',
            'rate_id',
            'modifier_id'
        )->orderBy('property_tax_rate_caps.priority');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_rate_id');
    }
}
