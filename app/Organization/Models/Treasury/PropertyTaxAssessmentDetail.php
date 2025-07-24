<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property Tax Assessment Detail
 *
 * This model stores the detail values for a property tax assessment.
 *
 * @property int $id
 * @property string $type The type of tax (e.g., property, firebrigade, environmental, street_lightning).
 * @property float $value
 * @property float $interest
 * @property float $incentive_discount
 * @property float $interest_discount
 * @property \App\Organization\Models\Treasury\PropertyTaxAssessment $assessment The property tax assessment this detail is associated with.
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
