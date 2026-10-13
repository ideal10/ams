<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Traits\HasActiveState;
use App\Traits\InMonthRangeScope;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Property Tax Incentive Discount
 *
 * This discount always spans one fiscal year, starting from the month it is
 * applied until the month it ends. The year columns allow tracking historical
 * changes in the discount values.
 *
 * @property int $id
 * @property bool $is_active
 * @property float $value
 * @property int $applies_from_month Month when the discount applies
 * @property int $applies_to_month Month when the discount ends
 * @property int $applies_from_year Year when the discount applies
 * @property int|null $applies_to_year Year when the discount ends
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class IncentiveDiscount extends Model
{
    use AuditsChanges, HasActiveState, HasFactory, InMonthRangeScope, InYearRangeScope;

    protected $table = 'property_tax_incentive_discounts';

    protected $fillable = [
        'value',
        'applies_from_month',
        'applies_to_month',
        'applies_from_year',
        'applies_to_year',
    ];
}
