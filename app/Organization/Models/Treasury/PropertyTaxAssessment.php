<?php

namespace App\Organization\Models\Treasury;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxRateSetting;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxStatute;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxIncentiveDiscount;
use App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxInterestDiscount;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * Property Tax Assessment
 *
 * This model stores the result of a yearly property tax assessment as a payable.
 *
 * @property int $id
 * @property int $fiscal_year
 * @property string $state The state of the assessment, e.g., 'pending', 'paid', etc.
 * @property float $total_value The total calculated value for the assessment.
 * @property float $total_interest The total calculated interest for the assessment.
 * @property float $total_incentive_discount The total calculated incentive discount for the assessment.
 * @property float $total_interest_discount The total calculated interest discount for the assessment.
 * @property float $total The total amount of the assessment. ($total_value + ($total_interest - $total_interest_discount) - $total_incentive_discount)
 * @property float|null $days_of_delay Amount of days of late interest applied.
 * @property \Illuminate\Support\Collection|null $details The details of the assessment, including the amounts for each tax type.
 * @property \Illuminate\Support\Collection $invoices Property tax invoices associated with this assessment.
 * @property \Illuminate\Support\Collection $statements Property tax statements associated with this assessment.
 * @property \App\Organization\Models\Treasury\PropertyRecord $property_record The property record used when calculating this assessment.
 * @property \App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxStatute $statute The statute used when calculating this assessment.
 * @property \App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxIncentiveDiscount|null $incentive_discount The incentive discount used when calculating this assessment.
 * @property \App\Organization\Models\Treasury\PropertyTaxSettings\PropertyTaxInterestDiscount|null $interest_discount The interest discount used when calculating this assessment.
 * @property int $property_record_id The ID of the property record used when calculating this assessment.
 * @property int $property_tax_statute_id The ID of the property tax statute used when calculating this assessment.
 * @property int|null $property_tax_incentive_discount_id The ID of the incentive discount used when calculating this assessment.
 * @property int|null $property_tax_interest_discount_id The ID of the interest discount used when calculating this assessment.
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PropertyTaxAssessment extends Model
{
    use HasFactory, SoftDeletes;

    #[Scope]
    protected function inYear(Builder $query, int $year): void
    {
        $query->where('fiscal_year', $year);
    }

    /**
     * @param array<int> $years
     */
    #[Scope]
    protected function years(Builder $query, array $years): void
    {
        $query->whereIn('fiscal_year', $years);
    }

    public function details(): HasMany
    {
        return $this->hasMany(PropertyTaxAssessmentDetail::class);
    }

    public function invoices(): MorphToMany
    {
        return $this->morphedByMany(PropertyTaxInvoice::class, 'property_tax_assessable');
    }

    public function statements(): MorphToMany
    {
        return $this->morphedByMany(PropertyTaxAccountStatement::class, 'property_tax_assessable');
    }

    public function property_record(): BelongsTo
    {
        return $this->belongsTo(PropertyRecord::class);
    }

    public function rate(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxRateSetting::class);
    }

    public function statute(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxStatute::class);
    }

    public function incentive_discount(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxIncentiveDiscount::class);
    }

    public function interest_discount(): BelongsTo
    {
        return $this->belongsTo(PropertyTaxInterestDiscount::class);
    }
}
