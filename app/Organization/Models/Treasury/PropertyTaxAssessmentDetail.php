<?php

namespace App\Organization\Models\Treasury;

use App\Organization\Models\Treasury\Settings\PropertyTaxRateSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Property Tax Assessment Detail
 *
 * @property int $id
 * @property string $type
 * @property float $value The calculated value/cost for this assessment detail.
 * @property float|null $interest The calculated interest for this assessment detail.
 * @property float|null $incentive_discount The calculated incentive discount for this assessment detail.
 * @property float|null $interest_discount The calculated interest discount for this assessment detail.
 * @property float $total The total calculated amount for this assessment detail. (($value - $incentive_discount) + ($interest - $interest_discount))
 * @property \App\Organization\Models\Treasury\Settings\PropertyTaxRateSetting $rate The property tax rate used when calculating this assessment.
 * @property \App\Organization\Models\Treasury\PropertyTaxAssessment $assessment The property tax assessment this detail is associated with.
 * @property int $rate_id The ID of the property tax rate setting used when calculating this assessment.
 * @property int $assessment_id The ID of the property tax assessment this detail is associated with.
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
    protected $with = ['rate', 'assessment'];

    /**
     * Get the previous assessment detail, with the same type, from the previous assessment by fiscal year.
     */
    public function getPreviousDetail(bool $strict = true): ?self
    {
        return $this->assessment
            ->getPreviousAssessment($strict)
            ->details()
            ->where('type', $this->type)
            ->first();
    }

    public function rate(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxRateSetting::class);
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxAssessment::class);
    }
}
