<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property Tax Assessment Detail
 *
 * @property int $id
 * @property float $value The calculated value/cost for this assessment detail.
 * @property float $interest The calculated interest for this assessment detail.
 * @property float $incentive_discount The calculated incentive discount for this assessment detail.
 * @property float $interest_discount The calculated interest discount for this assessment detail.
 * @property float $total The total calculated amount for this assessment detail. (($value - $incentive_discount) + ($interest - $interest_discount))
 * @property \App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting $rate The property tax rate used when calculating this assessment.
 * @property \App\Organization\Models\Treasury\PropertyTaxAssessment $assessment The property tax assessment this detail is associated with.
 * @property int $property_tax_rate_setting_id The ID of the property tax rate setting used when calculating this assessment.
 * @property int $property_tax_assessment_id The ID of the property tax assessment this detail is associated with.
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxAssessmentDetail extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'type',
        'value',
        'interest',
        'incentive_discount',
        'interest_discount'
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxAssessment::class);
    }
}
