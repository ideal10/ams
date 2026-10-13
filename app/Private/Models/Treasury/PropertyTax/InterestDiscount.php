<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Models\Concerns\AuditsChanges;
use App\Traits\HasActiveState;
use App\Traits\InYearRangeScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Property Tax Interest Discount
 *
 * @property int $id
 * @property bool $is_active
 * @property float $value
 * @property int $applies_from_year
 * @property int $applies_to_year
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class InterestDiscount extends Model
{
    use AuditsChanges, HasActiveState, HasFactory, InYearRangeScope;

    protected $table = 'property_tax_interest_discounts';

    protected $fillable = ['value', 'applies_from_year', 'applies_to_year'];
}
