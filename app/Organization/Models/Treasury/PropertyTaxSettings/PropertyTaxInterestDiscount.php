<?php

namespace App\Organization\Models\Treasury\PropertyTaxSettings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasIsTrashedAttribute;
use App\Traits\InYearRangeScope;

/**
 * Property Tax Interest Discount
 *
 * @property int $id
 * @property float $value
 * @property int $applies_from_year
 * @property int $applies_to_year
 * @property Illuminate\Support\Carbon|null $deleted_at
 * @property Illuminate\Support\Carbon|null $created_at
 * @property Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxInterestDiscount extends Model
{
    use HasFactory, SoftDeletes, HasIsTrashedAttribute, InYearRangeScope;

    protected $fillable = ['value', 'applies_from_year', 'applies_to_year'];
}
