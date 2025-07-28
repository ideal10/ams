<?php

namespace App\Organization\Models\Treasury\PropertyTaxSettings;

use App\Traits\HasIsTrashedAttribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\InMonthRangeScope;
use App\Traits\InYearRangeScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Property Tax Incentive Discount
 *
 * This discount always spans one fiscal year, starting from the month it is
 * applied until the month it ends. The year columns allow tracking historical
 * changes in the discount values.
 *
 * @property int $id
 * @property float $value
 * @property int $applies_from_month Month when the discount applies
 * @property int $applies_to_month Month when the discount ends
 * @property int $applies_from_year Year when the discount applies
 * @property int|null $applies_to_year Year when the discount ends
 * @property Illuminate\Support\Carbon|null $deleted_at
 * @property Illuminate\Support\Carbon|null $created_at
 * @property Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxIncentiveDiscount extends Model
{
    use HasFactory, SoftDeletes, HasIsTrashedAttribute, InMonthRangeScope, InYearRangeScope;

    protected $fillable = [
        'value',
        'applies_from_month',
        'applies_to_month',
        'applies_from_year',
        'applies_to_year'
    ];
}
