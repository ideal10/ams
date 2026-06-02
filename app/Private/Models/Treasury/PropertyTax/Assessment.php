<?php

namespace App\Private\Models\Treasury\PropertyTax;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Property Tax Assessment
 *
 * This model stores the result of a yearly property tax assessment as a payable.
 *
 * @property string $id
 * @property int $fiscal_year
 * @property float $total_value The total calculated value for the assessment.
 * @property float $total_interest The total calculated interest for the assessment.
 * @property float $total_incentive_discount The total calculated incentive discount for the assessment.
 * @property float $total_interest_discount The total calculated interest discount for the assessment.
 * @property float $total The total amount of the assessment. ($total_value + ($total_interest - $total_interest_discount) - $total_incentive_discount)
 * @property float|null $days_of_delay Amount of days of late interest applied.
 * @property \Illuminate\Support\Collection<\App\Private\Models\Treasury\PropertyTax\AssessmentDetail>|null $details The details of the assessment, including the amounts for each tax type.
 * @property \App\Private\Models\Treasury\PropertyRecord $record The property record used when calculating this assessment.
 * @property \App\Private\Models\Treasury\PropertyTax\Statute $statute The statute used when calculating this assessment.
 * @property \App\Private\Models\Treasury\PropertyTax\IncentiveDiscount|null $incentive_discount The incentive discount used when calculating this assessment.
 * @property \App\Private\Models\Treasury\PropertyTax\InterestDiscount|null $interest_discount The interest discount used when calculating this assessment.
 * @property \App\Private\Models\Treasury\PropertyTax\Invoice|\App\Private\Models\Treasury\PropertyTax\AccountStatement|null $assessable Invoices or statements associated with this assessment.
 * @property int $record_id The ID of the property record used when calculating this assessment.
 * @property int $statute_id The ID of the property tax statute used when calculating this assessment.
 * @property int|null $incentive_discount_id The ID of the incentive discount used when calculating this assessment.
 * @property int|null $interest_discount_id The ID of the interest discount used when calculating this assessment.
 * @property string|null $assessable_type The type of the assessable entity (e.g., invoice or statement).
 * @property int|null $assessable_id The ID of the assessable entity (e.g., invoice or statement).
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Assessment extends Model
{
    use HasUlids, HasFactory, SoftDeletes;

    protected $with = [
        'details',
        'record',
        'statute',
        'incentive_discount',
        'interest_discount'
    ];

    /**
     * Get the previous assessment by fiscal year for the same property record.
     */
    public function getPreviousAssessment(bool $strict = true): ?self
    {
        $record = $this->record;

        return self::query()
            ->whereHas('record', fn (Builder $query) => $query->where('property_id', $record->property_id))
            ->where('fiscal_year', $strict ? '<' : '=', $strict ? $this->fiscal_year : $this->fiscal_year - 1)
            ->orderByDesc('fiscal_year')
            ->first();
    }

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
        return $this->hasMany(AssessmentDetail::class, 'assessment_id');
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

    public function assessable(): MorphTo
    {
        return $this->morphTo();
    }
}
