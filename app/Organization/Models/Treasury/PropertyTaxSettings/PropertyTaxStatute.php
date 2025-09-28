<?php

namespace App\Organization\Models\Treasury\PropertyTaxSettings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\InYearRangeScope;
use App\Traits\InMonthRangeScope;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Property Tax Statute
 *
 * @property int $id
 * @property string $name
 * @property int|null $applies_from_year
 * @property int|null $applies_to_year
 * @property int|null $applies_from_month
 * @property int|null $applies_to_month
 * @property float $administrative_charge
 * @property bool $has_incentive_discount_on_debt
 * @property int|null $interest_start_year
 * @property int|null $interest_start_month
 * @property \Illuminate\Support\Collection<\App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting> $rates
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxStatute extends Model
{
    use HasFactory, SoftDeletes, InYearRangeScope, InMonthRangeScope;

    protected $guarded = [];

    public function rates(): HasMany
    {
        return $this->hasMany(PropertyTaxRateSetting::class, 'statute_id');
    }
}
