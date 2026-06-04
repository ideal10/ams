<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Traits\InYearRangeScope;
use App\Traits\TrashedAttribute;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Interest Discount
 *
 * @property int $id
 * @property float $value
 * @property int $applies_from_year
 * @property int $applies_to_year
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class InterestDiscount extends Model
{
    use HasFactory, InYearRangeScope, SoftDeletes, TrashedAttribute;

    protected $table = 'property_tax_interest_discounts';

    protected $fillable = ['value', 'applies_from_year', 'applies_to_year'];
}
