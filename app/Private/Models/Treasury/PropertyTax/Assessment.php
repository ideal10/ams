<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Enums\Treasury\PropertyTax\RateSettingType;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Money\Money;

/**
 * Property Tax Assessment
 *
 * This model stores the result of a yearly property tax assessment as a payable
 *
 * @property string $id
 * @property int $fiscal_year
 * @property Money $total_value The total calculated value for the assessment
 * @property Money $total_interest The total calculated interest for the assessment
 * @property Money $total_incentive_discount The total calculated incentive discount for the assessment
 * @property Money $total_interest_discount The total calculated interest discount for the assessment
 * @property Money $total The total amount of the assessment. ($total_value + ($total_interest - $total_interest_discount) - $total_incentive_discount)
 * @property float|null $days_of_delay Amount of days of late interest applied
 * @property Collection<AssessmentDetail>|null $details The details of the assessment, including the amounts for each tax type
 * @property-read AssessmentDetail|null $property_detail The unified property tax ("predial") detail
 * @property-read AssessmentDetail|null $fire_department_detail The fire department surcharge ("sobretasa bomberil") detail
 * @property-read AssessmentDetail|null $environmental_detail The environmental surcharge ("sobretasa ambiental") detail
 * @property-read AssessmentDetail|null $street_lighting_detail The street lighting ("alumbrado") detail
 * @property-read Money $surcharge_interest Combined late interest of the fire department and environmental surcharges
 * @property PropertyRecord $record The property record used when calculating this assessment
 * @property Statute $statute The statute used when calculating this assessment
 * @property IncentiveDiscount|null $incentive_discount The incentive discount used when calculating this assessment
 * @property InterestDiscount|null $interest_discount The interest discount used when calculating this assessment
 * @property Invoice|AccountStatement|null $assessable Invoices or statements associated with this assessment
 * @property int $record_id The ID of the property record used when calculating this assessment
 * @property int $statute_id The ID of the property tax statute used when calculating this assessment
 * @property int|null $incentive_discount_id The ID of the incentive discount used when calculating this assessment
 * @property int|null $interest_discount_id The ID of the interest discount used when calculating this assessment
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Assessment extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $table = 'property_tax_assessments';

    protected $with = [
        'record',
        'statute',
        'incentive_discount',
        'interest_discount',
    ];

    protected function casts(): array
    {
        return [
            'total_value' => MoneyCast::class,
            'total_interest' => MoneyCast::class,
            'total_incentive_discount' => MoneyCast::class,
            'total_interest_discount' => MoneyCast::class,
            'total' => MoneyCast::class,
        ];
    }

    #[Scope]
    protected function inYear(Builder $query, int $year): void
    {
        $query->where('property_tax_assessments.fiscal_year', $year);
    }

    /**
     * @param  array<int>  $years
     */
    #[Scope]
    protected function years(Builder $query, array $years): void
    {
        $query->whereIn('property_tax_assessments.fiscal_year', $years);
    }

    public function details(): HasMany
    {
        return $this->hasMany(AssessmentDetail::class, 'assessment_id');
    }

    public function detailOfType(RateSettingType $type): ?AssessmentDetail
    {
        return $this->details->firstWhere('type', $type->value);
    }

    protected function propertyDetail(): Attribute
    {
        return Attribute::make(get: fn (): ?AssessmentDetail => $this->detailOfType(RateSettingType::PROPERTY));
    }

    protected function fireDepartmentDetail(): Attribute
    {
        return Attribute::make(get: fn (): ?AssessmentDetail => $this->detailOfType(RateSettingType::FIRE_DEPARTMENT));
    }

    protected function environmentalDetail(): Attribute
    {
        return Attribute::make(get: fn (): ?AssessmentDetail => $this->detailOfType(RateSettingType::ENVIRONMENTAL));
    }

    protected function streetLightingDetail(): Attribute
    {
        return Attribute::make(get: fn (): ?AssessmentDetail => $this->detailOfType(RateSettingType::STREET_LIGHTING));
    }

    protected function surchargeInterest(): Attribute
    {
        return Attribute::make(
            get: fn (): Money => ($this->fire_department_detail?->interest ?? MoneyFactory::zero())
                ->add($this->environmental_detail?->interest ?? MoneyFactory::zero()),
        );
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class, 'record_id');
    }

    public function statute(): BelongsTo
    {
        return $this->belongsTo(Statute::class, 'statute_id');
    }

    public function incentive_discount(): BelongsTo
    {
        return $this->belongsTo(IncentiveDiscount::class, 'incentive_discount_id');
    }

    public function interest_discount(): BelongsTo
    {
        return $this->belongsTo(InterestDiscount::class, 'interest_discount_id');
    }
}
