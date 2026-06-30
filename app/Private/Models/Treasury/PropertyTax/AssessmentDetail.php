<?php

namespace App\Private\Models\Treasury\PropertyTax;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Assessment Detail
 *
 * @property string $id
 * @property string $type
 * @property float $value The calculated value/cost for this assessment detail, after any rate caps applied.
 * @property float|null $uncapped_value The value before rate caps were applied; null when no cap fired.
 * @property float|null $interest The calculated interest for this assessment detail.
 * @property float|null $incentive_discount The calculated incentive discount for this assessment detail.
 * @property float|null $interest_discount The calculated interest discount for this assessment detail.
 * @property float $total The total calculated amount for this assessment detail. (($value - $incentive_discount) + ($interest - $interest_discount))
 * @property RateSetting $rate The property tax rate used when calculating this assessment.
 * @property Assessment $assessment The property tax assessment this detail is associated with.
 * @property int $rate_id The ID of the property tax rate setting used when calculating this assessment.
 * @property int $assessment_id The ID of the property tax assessment this detail is associated with.
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AssessmentDetail extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $table = 'property_tax_assessment_details';

    protected $fillable = [
        'type',
        'value',
        'interest',
        'incentive_discount',
        'interest_discount',
    ];

    protected $with = ['rate'];

    public function rate(): BelongsTo
    {
        return $this->belongsTo(RateSetting::class, 'rate_id');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }
}
