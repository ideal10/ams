<?php

namespace App\Organization\Models\Treasury\PropertyTaxSettings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\InYearRangeScope;
use App\Traits\InMonthRangeScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Property Tax Rate Setting
 *
 * @property int $id
 * @property string $type The type of tax (e.g., property, fire_department, environmental, street_lightning).
 * @property float $value The tax rate value.
 * @property float|null $min_value The minimum result value for the rate.
 * @property float $divisor A divisor for the rate, e.g., 100 for percentage rates
 * @property int $applies_from_year
 * @property int|null $applies_to_year
 * @property int|null $applies_from_month
 * @property int|null $applies_to_month
 * @property bool $has_incentive_discount
 * @property bool $has_interest
 * @property bool $has_interest_discount
 * @property \App\Organization\Models\Treasury\PropertyTaxStatute $statute
 * @property \Illuminate\Support\Collection<\App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateFilter> $filters
 * @property \App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting|null $parent Apply this rate to the result of this parent rate setting
 * @property int $statute_id
 * @property int|null $filter_id
 * @property int|null $parent_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxRateSetting extends Model
{
    use HasFactory, SoftDeletes, InYearRangeScope, InMonthRangeScope;

    protected $fillable = [
        'type',
        'value',
        'min_value',
        'divisor',
        'applies_from_year',
        'applies_to_year',
        'applies_from_month',
        'applies_to_month',
        'property_tax_statute_id',
        'property_tax_rate_filter_id',
        'property_tax_rate_setting_id'
    ];

    public function statute(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxStatute::class);
    }

    public function filters(): BelongsToMany
    {
        return $this->belongsToMany(
            PropertyTaxRateFilter::class,
            'property_tax_filter_rate',
            'rate_id',
            'filter_id'
        );
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_rate_id');
    }
}
