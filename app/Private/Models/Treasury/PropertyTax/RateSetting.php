<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Enums\Treasury\PropertyTax\RateSettingType;
use App\Private\Support\Treasury\PropertyTax\DivisorLabeler;
use App\Traits\HasActiveState;
use App\Traits\InMonthRangeScope;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Collection;
use Money\Money;

/**
 * Property Tax Rate Setting
 *
 * @property int $id
 * @property bool $is_active
 * @property string $type The type of tax (e.g., property, fire_department, environmental, street_lightning)
 * @property float $value The tax rate value
 * @property Money|null $min_value The minimum result value for the rate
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
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class RateSetting extends Model
{
    use HasActiveState, HasFactory, InMonthRangeScope, InYearRangeScope;

    protected $table = 'property_tax_rate_settings';

    protected $appends = [
        'type_label',
        'divisor_label',
    ];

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

    protected function casts(): array
    {
        return [
            'min_value' => MoneyCast::class,
        ];
    }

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

    protected function typeLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): string => RateSettingType::tryFrom($this->type)?->label() ?? $this->type,
        );
    }

    protected function divisorLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => DivisorLabeler::label($this->divisor),
        );
    }
}
