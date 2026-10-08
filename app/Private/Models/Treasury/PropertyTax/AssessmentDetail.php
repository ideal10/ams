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
 * @property-read string|null $pre_floor_net_value The taxable amount before the concept's min_value floor was applied (value minus incentive discount).
 * @property-read bool $min_value_applied Whether the concept's min_value floor overrode the naturally-calculated net value.
 * @property ConceptRate $conceptRate The property tax concept rate used when calculating this assessment.
 * @property Assessment $assessment The property tax assessment this detail is associated with.
 * @property int $concept_rate_id The ID of the property tax concept rate used when calculating this assessment.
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

    protected $appends = ['pre_floor_net_value', 'min_value_applied'];

    protected $with = ['conceptRate.concept', 'conceptRate.filters'];

    protected function netAmount(): Attribute
    {
        return Attribute::make(
            get: fn (): Money => $this->net_value ?? $this->value->subtract($this->incentive_discount ?? MoneyFactory::zero()),
        );
    }

    protected function preFloorNetValue(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->value === null
                ? null
                : MoneyFactory::toDecimalString($this->value->subtract($this->incentive_discount ?? MoneyFactory::zero())),
        );
    }

    protected function minValueApplied(): Attribute
    {
        return Attribute::make(
            get: function (): bool {
                $minValue = $this->conceptRate !== null
                    ? $this->conceptRate->concept?->min_value
                    : $this->statuteConceptMinValue();

                return $minValue !== null && $this->net_value !== null && $this->net_value->equals($minValue);
            },
        );
    }

    /**
     * Details calculated from a record's cached rate_per_mille carry no
     * concept rate, so the concept is found through the assessment's statute
     * and the detail's type instead.
     */
    protected function statuteConceptMinValue(): ?Money
    {
        return Concept::query()
            ->whereIn('statute_id', Assessment::query()->whereKey($this->assessment_id)->select('statute_id'))
            ->where('type', $this->type)
            ->first()
            ?->min_value;
    }

    public function conceptRate(): BelongsTo
    {
        return $this->belongsTo(ConceptRate::class, 'concept_rate_id');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }
}
