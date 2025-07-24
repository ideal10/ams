<?php

namespace App\Organization\Models\Treasury\PropertyTaxSettings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\InYearRangeScope;
use App\Traits\InMonthRangeScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property Tax Rate Setting
 *
 * @property int $id
 * @property string $name
 * @property float|null $value The tax rate value, e.g., 0.01
 * @property float|null $divisor An optional divisor for the rate, e.g., 100 for percentage rates
 * @property int $applies_from_year
 * @property int|null $applies_to_year
 * @property int|null $applies_from_month
 * @property int|null $applies_to_month
 * @property \App\Organization\Models\Treasury\PropertyTaxStatute $statute
 * @property int $property_tax_statute_id
 * @property \App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateFilter|null $rate_filter
 * @property int|null $rate_filter_id
 * @property \App\Organization\Enums\Treasury\PropertyTaxRateSetting|null $parent Apply this rate to the result of a parent rate setting
 * @property int|null $property_tax_rate_setting_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxRateSetting extends Model
{
    use HasFactory, SoftDeletes, InYearRangeScope, InMonthRangeScope;

    protected $fillable = [
        'name',
        'value',
        'applies_from_year',
        'applies_to_year',
        'applies_from_month',
        'applies_to_month',
        'property_tax_statute_id',
        'rate_filter_id',
        'property_tax_rate_setting_id'
    ];

    public function statute(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxStatute::class);
    }

    public function rate_filter(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxRateFilter::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class);
    }
}
