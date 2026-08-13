<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Money\Money;

/**
 * Property Tax Assessment Detail
 *
 * @property string $id
 * @property string $type
 * @property Money|null $gross_value The raw calculated value before any rate caps are applied (appraisal × rate / divisor).
 * @property Money $value The calculated value after rate caps are applied; equals gross_value when no cap fires.
 * @property Money|null $incentive_discount The incentive discount deducted from value (percentage of value).
 * @property Money|null $net_value The taxable amount after incentive discount and minimum value are applied; basis for interest calculation.
 * @property Money|null $interest The late interest calculated on net_value.
 * @property Money|null $interest_discount The discount applied to interest.
 * @property Money $total Final amount owed: net_value + interest - interest_discount.
 * @property array<int, array{type: string, values: array}>|null $applied_caps The rate caps that fired for this detail, snapshotted at calculation time.
 * @property-read Money $net_amount The net taxable amount (net_value, or value minus incentive discount for legacy rows without one).
 * @property Concept $concept The property tax concept used when calculating this assessment.
 * @property Assessment $assessment The property tax assessment this detail is associated with.
 * @property int $concept_id The ID of the property tax concept used when calculating this assessment.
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
        'gross_value',
        'value',
        'incentive_discount',
        'net_value',
        'interest',
        'interest_discount',
        'total',
        'applied_caps',
    ];

    protected function casts(): array
    {
        return [
            'applied_caps' => 'array',
            'gross_value' => MoneyCast::class,
            'value' => MoneyCast::class,
            'incentive_discount' => MoneyCast::class,
            'net_value' => MoneyCast::class,
            'interest' => MoneyCast::class,
            'interest_discount' => MoneyCast::class,
            'total' => MoneyCast::class,
        ];
    }

    protected $with = ['concept'];

    protected function netAmount(): Attribute
    {
        return Attribute::make(
            get: fn (): Money => $this->net_value ?? $this->value->subtract($this->incentive_discount ?? MoneyFactory::zero()),
        );
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'concept_id');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }
}
